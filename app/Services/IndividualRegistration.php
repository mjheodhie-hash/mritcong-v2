<?php

namespace App\Services;

use App\Models\EditionSetting;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class IndividualRegistration
{
    public const TICKET = 'mritcong.individual.agreement';
    public const DONE = 'mritcong.individual.completed';

    public function configuration(bool $lock = false): ?array
    {
        $q = DB::table('congress_editions')->where('status','published')->where('is_current',true);
        $edition = ($lock ? $q->lockForUpdate() : $q)->first();
        $now = CarbonImmutable::now('Asia/Manila');
        if (!$edition || !$edition->end_date || $edition->end_date < $now->toDateString()) return null;
        $s = EditionSetting::forEdition($edition->id)->published()->first();
        if (!$s || !$s->public_individual_enabled || !$s->individual_opens_at || !$s->individual_closes_at
            || $now->lt($s->individual_opens_at) || $now->gte($s->individual_closes_at)
            || blank($s->registration_terms) || blank($s->no_refund_policy)) return null;
        // Unsupported custom requirements must not be silently bypassed.
        if (!empty($s->participant_fields)) return null;
        $privacy = DB::table('privacy_policies')->where('audience','participant')->where('status','published')
            ->where('congress_edition_id',$edition->id)->first()
            ?? DB::table('privacy_policies')->where('audience','participant')->where('status','published')->whereNull('congress_edition_id')->first();
        if (!$privacy || blank($privacy->content) || !hash_equals($privacy->content_hash,hash('sha256',$privacy->content))) return null;
        $early = $s->early_bird_enabled && $s->early_bird_ends_at && $now->lt($s->early_bird_ends_at)
            && (!$s->early_bird_starts_at || $now->gte($s->early_bird_starts_at));
        $fee = $early ? $s->early_bird_fee_centavos : $s->regular_fee_centavos;
        // This first workflow accepts paid online registrations only.
        if ($fee === null || $fee <= 0 || !$edition->capacity) return null;
        $methods = DB::table('edition_payment_methods')->where('edition_setting_id',$s->id)->where('is_active',true)
            ->whereIn('method_type',['bank_transfer','e_wallet'])->whereNotNull('account_number')->whereNotNull('account_name')
            ->orderBy('sort_order')->get(['id','provider_name','account_name','account_number','instructions','payment_qr_path'])
            ->filter(fn ($method) => filled($method->account_number) && filled($method->account_name) && filled($method->instructions))->values();
        $institutions = DB::table('institutions')->where('is_active',true)
            ->whereIn('id',DB::table('edition_institutions')->where('edition_setting_id',$s->id)->where('is_eligible',true)->select('institution_id'))
            ->orderBy('name')->get(['id','name','abbreviation']);
        if ($methods->isEmpty() || $institutions->isEmpty()) return null;
        $revision = hash('sha256',json_encode([$edition->id,$s->id,$privacy->id,$privacy->content_hash,
            hash('sha256',$s->registration_terms),hash('sha256',$s->no_refund_policy),$fee],JSON_THROW_ON_ERROR));
        return compact('edition','s','privacy','fee','early','methods','institutions','revision');
    }

    public function ticket(array $c): array
    {
        return ['revision'=>$c['revision'],'key'=>(string)Str::uuid(),'at'=>now()->timestamp];
    }

    public function validTicket(mixed $ticket, array $c): bool
    {
        return is_array($ticket) && isset($ticket['revision'],$ticket['key'],$ticket['at'])
            && is_string($ticket['revision']) && hash_equals($c['revision'],$ticket['revision'])
            && is_string($ticket['key']) && Str::isUuid($ticket['key'])
            && $ticket['at'] <= now()->timestamp && $ticket['at'] >= now()->subHours(2)->timestamp;
    }

    public static function normalize(string $value): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u',' ',$value)));
    }

    public static function reference(string $value): string
    {
        return mb_strtoupper(preg_replace('/\s+/u','',trim($value)));
    }

    public static function centavos(string $value): int
    {
        $p = explode('.',$value);
        return ((int)$p[0])*100+(int)str_pad($p[1]??'',2,'0');
    }

    private function fail(string $message, string $field = 'registration'): never
    {
        throw ValidationException::withMessages([$field=>$message]);
    }

    public function submit(array $data, array $ticket, UploadedFile $receipt): object
    {
        $path = null;
        try {
            return DB::transaction(function () use ($data,$ticket,$receipt,&$path) {
                // Serializes submissions and configuration changes for the current edition.
                $c = $this->configuration(true);
                if (!$c || !$this->validTicket($ticket,$c)) $this->fail('Registration or the agreement changed. Please start again.');
                $e = $c['edition']; $s = $c['s']; $fee = $c['fee'];
                $existing = DB::table('registrations')->where('public_id',$ticket['key'])->first();
                if ($existing) return $existing;
                $institution = $c['institutions']->firstWhere('id',(int)$data['institution_id']);
                $method = $c['methods']->firstWhere('id',(int)$data['payment_method_id']);
                if (!$institution || !$method) $this->fail('Select an available school and payment method.');
                $reserved = (int)DB::table('registrations')->where('congress_edition_id',$e->id)
                    ->whereIn('status',['pending','on_hold','approved'])->sum('participant_count');
                if ($reserved >= (int)$e->capacity) $this->fail('All available places have been reserved.');
                $name = self::normalize($data['full_name']);
                $email = mb_strtolower(trim($data['email']));
                if (DB::table('registrations as r')->join('participants as p','p.registration_id','=','r.id')
                    ->where('r.congress_edition_id',$e->id)->whereIn('r.status',['pending','on_hold','approved'])
                    ->where('p.status','active')->where('p.normalized_name',$name)->whereRaw('lower(p.email) = ?',[$email])->exists())
                    $this->fail('A registration with this name and email already exists. Contact the organizer for help.');
                $ref = self::reference($data['payment_reference']);
                if ($ref === '') $this->fail('Enter a payment reference.','payment_reference');
                // Retain original evidence; allow only a validated image or PDF, never executable files.
                $size = $receipt->getSize();
                $mime = $receipt->getMimeType();
                $bytes = file_get_contents($receipt->getRealPath());
                if ($bytes === false || !$size || $size > min((int)$s->receipt_max_bytes, 5*1024*1024))
                    $this->fail('Receipt is too large or unreadable.','receipt');
                if ($mime === 'application/pdf') {
                    if (!str_starts_with($bytes,'%PDF-') || !str_contains(substr($bytes,-2048),'%%EOF'))
                        $this->fail('Upload a valid PDF.','receipt');
                    $ext='pdf';
                } else {
                    $info=@getimagesizefromstring($bytes);
                    if (!$info || !in_array($info[2],[IMAGETYPE_PNG,IMAGETYPE_JPEG],true)
                        || !in_array($mime,['image/png','image/jpeg'],true)
                        || $info[0]*$info[1]>16000000 || !function_exists('imagecreatefromstring'))
                        $this->fail('Upload a valid PNG or JPEG image.','receipt');
                    $image=@imagecreatefromstring($bytes);
                    if (!$image) $this->fail('The image could not be opened.','receipt');
                    imagedestroy($image);
                    $ext=$info[2]===IMAGETYPE_PNG?'png':'jpg';
                }
                $amount=self::centavos($data['payment_amount']);
                if ($amount < $fee) $this->fail('The reported amount is less than the registration fee.','payment_amount');
                $now=now();
                DB::table('registration_counters')->insertOrIgnore(['kind'=>'individual','last_number'=>0,'created_at'=>$now,'updated_at'=>$now]);
                $counter=DB::table('registration_counters')->where('kind','individual')->lockForUpdate()->first();
                $number=(int)$counter->last_number+1;
                DB::table('registration_counters')->where('kind','individual')->update(['last_number'=>$number,'updated_at'=>$now]);
                $code='ATT-IND-'.str_pad((string)$number,6,'0',STR_PAD_LEFT);
                $id=DB::table('registrations')->insertGetId([
                    'public_id'=>$ticket['key'],'reference_code'=>$code,'congress_edition_id'=>$e->id,'edition_setting_id'=>$s->id,
                    'institution_id'=>$institution->id,'institution_name_snapshot'=>$institution->name,'kind'=>'individual','source'=>'public','status'=>'pending',
                    'contact_name'=>$data['full_name'],'contact_email'=>$email,'contact_number'=>$data['contact_number'],
                    'participant_count'=>1,'paid_slots'=>1,'free_slots'=>0,'faculty_count_mode'=>'member_roles','declared_faculty_count'=>$data['role']==='faculty'?1:0,
                    'unit_fee_centavos'=>$fee,'gross_centavos'=>$fee,'discount_centavos'=>0,'amount_due_centavos'=>$fee,
                    'pricing_snapshot'=>json_encode(['setting_id'=>$s->id,'version'=>$s->version,'early_bird'=>$c['early'],'fee_centavos'=>$fee],JSON_THROW_ON_ERROR),
                    'submitted_at'=>$now,'created_at'=>$now,'updated_at'=>$now,
                ]);
                DB::table('participants')->insert(['public_id'=>(string)Str::uuid(),'participant_code'=>$code.'-01','registration_id'=>$id,'slot_number'=>1,
                    'full_name'=>$data['full_name'],'normalized_name'=>$name,'email'=>$email,'contact_number'=>$data['contact_number'],
                    'role'=>$data['role'],'role_detail'=>$data['role_detail'],'fee_class'=>'paid','slot_fee_centavos'=>$fee,'created_at'=>$now,'updated_at'=>$now]);
                $path='registration-receipts/'.Str::uuid().'.'.$ext;
                if (!Storage::disk('local')->put($path,$bytes)) $this->fail('Receipt storage failed. Please try again.','receipt');
                $file=DB::table('registration_files')->insertGetId(['public_id'=>(string)Str::uuid(),'registration_id'=>$id,'kind'=>'receipt',
                    'disk'=>'local','storage_path'=>$path,'original_name'=>Str::limit(basename($receipt->getClientOriginalName()),200,''),
                    'mime_type'=>$mime,'size_bytes'=>$size,'sha256'=>hash('sha256',$bytes),'uploaded_at'=>$now]);
                DB::table('payment_claims')->insert(['public_id'=>(string)Str::uuid(),'registration_id'=>$id,'edition_payment_method_id'=>$method->id,
                    'receipt_file_id'=>$file,'submitted_reference'=>$data['payment_reference'],'normalized_reference'=>$ref,
                    'submitted_amount_centavos'=>$amount,'status'=>'pending','submitted_at'=>$now,'created_at'=>$now,'updated_at'=>$now]);
                DB::table('privacy_acknowledgments')->insert(['public_id'=>(string)Str::uuid(),'privacy_policy_id'=>$c['privacy']->id,
                    'subject_reference'=>$ticket['key'],'congress_edition_id'=>$e->id,'context'=>'individual_registration','method'=>'online',
                    'policy_content_hash'=>$c['privacy']->content_hash,'acknowledged_at'=>$now->setTimestamp($ticket['at']),'created_at'=>$now]);
                foreach (['registration_terms'=>$s->registration_terms,'no_refund'=>$s->no_refund_policy] as $kind=>$content) {
                    DB::table('registration_policy_acknowledgments')->insert(['registration_id'=>$id,'edition_setting_id'=>$s->id,
                        'policy_type'=>$kind,'policy_content_hash'=>hash('sha256',$content),'acknowledged_by_name'=>$data['full_name'],
                        'signer_capacity'=>'participant','method'=>'online','acknowledged_at'=>$now->setTimestamp($ticket['at']),'created_at'=>$now]);
                }
                DB::table('audit_logs')->insert(['public_id'=>(string)Str::uuid(),'congress_edition_id'=>$e->id,'actor_type'=>'public',
                    'module'=>'registration','action'=>'registration.submitted','subject_type'=>'registration','subject_id'=>(string)$id,'result'=>'success','occurred_at'=>$now]);
                return DB::table('registrations')->where('id',$id)->first();
            });
        } catch (Throwable $ex) {
            if ($path) Storage::disk('local')->delete($path);
            throw $ex;
        }
    }
}
