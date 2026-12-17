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

    public function configuration(bool $lock = false, string $kind = 'individual', ?\App\Models\User $actor = null): ?array
    {
        $q = DB::table('congress_editions')->where('status','published')->where('is_current',true);
        $edition = ($lock ? $q->lockForUpdate() : $q)->first();
        $now = CarbonImmutable::now('Asia/Manila');
        if (!$edition || (!$actor && app()->isProduction() && str_starts_with($edition->slug,'qa-')) || !$edition->congress_date || $edition->congress_date < $now->toDateString()) return null;
        $s = EditionSetting::forEdition($edition->id)->published()->first();
        if ($actor && (!in_array($kind,['individual','bulk'],true) || !app(PersonnelAuthorization::class)->allows($actor,'registration.manage',$edition->id))) return null;
        if (!$s || blank($s->registration_terms) || blank($s->no_refund_policy)) return null;
        if ($s->automatic_registration) {
            if (!$actor && (!$s->{$kind.'_closes_at'} || $now->gte($s->{$kind.'_closes_at'}))) return null;
        } elseif ($actor ? !$s->internal_participant_enabled : (!$s->{'public_'.$kind.'_enabled'} || !$s->{$kind.'_opens_at'} || !$s->{$kind.'_closes_at'}
            || $now->lt($s->{$kind.'_opens_at'}) || $now->gte($s->{$kind.'_closes_at'}))) return null;
        // Unsupported custom requirements must not be silently bypassed.
        $questions=RegistrationQuestions::forScope($s->participant_fields,$kind);
        if ($questions===null || ($kind==='bulk' && !empty($s->bulk_registration_options))) return null;
        $policies = app(RegistrationPrivacy::class);
        $privacy = $policies->resolve($edition->id, 'participant');
        if (!$privacy) return null;
        if (($s->email_options['automatic_readiness'] ?? false) === true) {
            if (!$policies->valid($policies->unified())) return null;
            // Use the currently acknowledged public notice; leave immutable stored snapshots intact.
            $s->registration_terms = $privacy->content;
            $s->no_refund_policy = $privacy->content;
        }
        $representative = null;
        if ($kind==='bulk') {
            $representative = $policies->resolve($edition->id, 'representative');
            if (!$representative) return null;
        }
        $early = $s->early_bird_enabled && $s->early_bird_ends_at && $now->lt($s->early_bird_ends_at)
            && (!$s->early_bird_starts_at || $now->gte($s->early_bird_starts_at));
        $fee = $early ? $s->early_bird_fee_centavos : $s->regular_fee_centavos;
        // A configured zero fee is free; a missing fee is not.
        if ($fee === null || $fee < 0 || !$edition->capacity) return null;
        $methods = PaymentMethods::available((int) $s->id);
        if ($fee === 0) $methods = collect();
        $institutions = DB::table('institutions')->where('is_active',true)
            ->where(fn($q)=>$q->whereIn('id',DB::table('edition_institutions')->where('edition_setting_id',$s->id)->where('is_eligible',true)->select('institution_id'))->orWhereNotNull('directory_requested_at'))
            ->orderBy('name')->get(['id','name','abbreviation']);
        if ($fee > 0 && $methods->isEmpty()) return null;
        $revision = hash('sha256',json_encode([$edition->id,$s->id,$privacy->id,$privacy->content_hash,
            hash('sha256',$s->registration_terms),hash('sha256',$s->no_refund_policy),$fee,$early,$kind,$representative?->id,$representative?->content_hash],JSON_THROW_ON_ERROR));
        // Historical settings may still contain the old flag. Never allow new walk-ins.
        $walkIn=false;
        if ($actor) $revision=hash('sha256',$revision.':internal:'.$actor->id.':'.(int)$walkIn);
        return compact('edition','s','privacy','fee','early','methods','institutions','revision','kind','representative','walkIn','questions');
    }

    // Public requests can reference an unlisted institution, but cannot activate it.
    // The current-edition lock in submit serializes all requests, including duplicates.
    private function institution(array $data, array $c, ?\App\Models\User $actor): ?object
    {
        if ((int)$data['institution_id']!==0) return $c['institutions']->firstWhere('id',(int)$data['institution_id']);
        $name=trim(preg_replace('/\s+/u',' ',(string)($data['other_institution']??'')));
        $address=trim((string)($data['institution_address']??''));
        if ($name==='' || mb_strlen($name)>255 || $address==='' || mb_strlen($address)>500 || preg_match('/[\x00-\x1f\x7f]/u',$name.$address)) $this->fail('Enter the complete institution name and address.','other_institution');
        $existing=DB::table('institutions')->whereRaw('lower(btrim(name)) = ?', [mb_strtolower($name)])->orderBy('id')->lockForUpdate()->first();
        if ($existing) {
            if (!$existing->is_active && !$existing->directory_requested_at) $this->fail('This institution needs organizer review. Please contact the organizer.','other_institution');
            return $existing;
        }
        $now=now();
        $id=DB::table('institutions')->insertGetId(['name'=>$name,'type'=>'other','is_active'=>false,'directory_requested_at'=>$now,'directory_request_address'=>$address,'created_at'=>$now,'updated_at'=>$now]);
        DB::table('audit_logs')->insert(['public_id'=>(string)Str::uuid(),'congress_edition_id'=>$c['edition']->id,'actor_user_id'=>$actor?->id,'actor_type'=>$actor?'personnel':'public','actor_role'=>$actor?'registration_committee':null,'module'=>'editions','action'=>'institution.directory_requested','subject_type'=>'institution','subject_id'=>(string)$id,'result'=>'success','occurred_at'=>$now]);
        return DB::table('institutions')->where('id',$id)->sole();
    }

    public function internalCategories(array $c): array
    {
        return ['prior_arrangement','timely_payment','technical_failure','organizer_authorized_addition'];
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
            && WorkflowInput::withinLifetime($ticket['at'],now()->timestamp,7200);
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

    public static function hasPaymentQr(?object $method): bool {return $method && PaymentMethods::supportsQr((string)$method->method_type,(string)$method->provider_name) && filled($method->payment_qr_path??null);}
    private function fail(string $message, string $field = 'registration'): never
    {
        throw ValidationException::withMessages([$field=>$message]);
    }

    public function submit(array $data, array $ticket, ?UploadedFile $receipt, ?UploadedFile $roster = null, ?\App\Models\User $actor = null, ?UploadedFile $evidence = null): object
    {
        $path = null; $rosterPath = null; $evidencePath = null;
        try {
            return DB::transaction(function () use ($data,$ticket,$receipt,$roster,$actor,$evidence,&$path,&$rosterPath,&$evidencePath) {
                // Serializes submissions and configuration changes for the current edition.
                $kind=$roster?'bulk':'individual';
                if ($actor && !DB::table('users')->where('id',$actor->id)->where('is_active',true)->whereNotNull('email_verified_at')->lockForUpdate()->first()) abort(403);
                $c = $this->configuration(true,$kind,$actor);
                if (!$c || !$this->validTicket($ticket,$c)) $this->fail('Registration or the agreement changed. Please start again.');
                $e = $c['edition']; $s = $c['s']; $fee = $c['fee'];
                $source=$actor ? 'internal' : 'public';
                if ($actor && ($data['internal_category']??null)==='walk_in') $this->fail('Walk-in registration is not allowed.','internal_category');
                $existing = DB::table('registrations')->where('public_id',$ticket['key'])->first();
                if ($existing) {
                    if ($existing->source !== $source || ($actor && (int)$existing->encoded_by !== (int)$actor->id)) $this->fail('Registration request does not match its original source.');
                    return $existing;
                }
                $extra=RegistrationQuestions::snapshot($c['questions'],$data['additional_answers']??null);
                $metadata=$roster?['participant_notice_id'=>$c['privacy']->id,'participant_notice_hash'=>$c['privacy']->content_hash,'representative_confirmed_notice_distribution'=>true,'roster_schema'=>3,'roster_mapping'=>$ticket['roster_mapping']??null,'roster_format'=>strtolower($roster->getClientOriginalExtension()),'roster_worksheet'=>$ticket['roster_worksheet']??null]:[];
                if($extra)$metadata['custom_answers']=$extra;
                $evidenceBytes=null; $ackTime=null;
                if ($actor) {
                    if (!$evidence || !in_array($data['internal_category']??null,$this->internalCategories($c),true) || mb_strlen(trim($data['internal_reason']??''))<10 || !($data['evidence_confirmed']??false)) $this->fail('Documented organizer authorization and signed agreements are required.');
                    $ackTime=CarbonImmutable::createFromFormat('!Y-m-d\TH:i',$data['acknowledged_at'],'Asia/Manila')->utc();
                    if (($roster && $ackTime->lt(CarbonImmutable::parse($c['representative']->published_at)->startOfMinute())) || $ackTime->gt(now()) || $ackTime->lt(CarbonImmutable::parse($s->published_at)->startOfMinute()) || $ackTime->lt(CarbonImmutable::parse($c['privacy']->published_at)->startOfMinute())) $this->fail('Acknowledgment must be for the current published agreements and cannot be in the future.','acknowledged_at');
                    $evidenceBytes=file_get_contents($evidence->getRealPath());
                    if ($evidenceBytes===false || !$evidence->getSize() || $evidence->getSize()>min((int)$s->supporting_document_max_bytes,5*1024*1024) || $evidence->getMimeType()!=='application/pdf' || !str_starts_with($evidenceBytes,'%PDF-') || !str_contains(substr($evidenceBytes,-2048),'%%EOF')) $this->fail('Upload a valid signed PDF evidence document within the configured limit.','evidence');
                }
                $institution = $this->institution($data,$c,$actor);
                $method = $fee > 0 ? $c['methods']->firstWhere('id',(int)($data['payment_method_id']??0)) : null;
                if (!$institution || ($fee > 0 && !$method)) $this->fail('Select an available school and, for paid registration, a payment method.');
                $reserved = (int)DB::table('registrations')->where('congress_edition_id',$e->id)
                    ->whereIn('status',['pending','on_hold','approved'])->sum('participant_count');
                $format=$roster?strtolower($roster->getClientOriginalExtension()):null;
                if($roster&&$format!==($ticket['roster_format']??'csv'))$this->fail('Preview the current roster format before submitting.','roster');
                $members=$roster ? BulkRoster::parse($roster,$c,$ticket['roster_mapping']??null,$ticket['roster_worksheet']??null) : [['full_name'=>$data['full_name'],'email'=>$data['email'],'contact_number'=>$data['contact_number'],'role'=>$data['role'],'role_detail'=>$data['role_detail']??null]+ParticipantDetails::normalize($data)];
                if ($roster && (!isset($data['roster_hash'],$ticket['roster_hash']) || !hash_equals($ticket['roster_hash'],$data['roster_hash']) || !hash_equals(hash_file('sha256',$roster->getRealPath()),$data['roster_hash']))) $this->fail('Preview the current roster before submitting.','roster');
                $count=count($members);
                $quote=BulkRoster::quote($c,$count); $fee=$quote['fee']; $free=$quote['free']; $due=$quote['due'];
                if ($reserved+$count > (int)$e->capacity) $this->fail('All available places have been reserved.');
                $name = self::normalize($data['full_name']);
                $email = mb_strtolower(trim($data['email']));
                if (!$roster && DB::table('registrations as r')->join('participants as p','p.registration_id','=','r.id')
                    ->where('r.congress_edition_id',$e->id)->whereIn('r.status',['pending','on_hold','approved'])
                    ->where('p.status','active')->where('p.normalized_name',$name)->where(fn($q)=>$q->whereRaw('lower(p.email) = ?',[$email])->orWhere(fn($q)=>$q->whereNull('p.email')->where('r.institution_id',$institution->id)))->exists())
                    $this->fail('A registration with this name and email already exists. Contact the organizer for help.');
                // Repeat the same roster-wide check under the edition lock even
                // when preview succeeded; another submission may have intervened.
                if ($roster) BulkRoster::assertAvailableEmails($members, (int) $e->id);
                else {
                    $memberEmail=RegistrationEmailVerification::normalize((string)$members[0]['email']);
                    if(!filter_var($memberEmail,FILTER_VALIDATE_EMAIL))$this->fail('Each attendee needs a valid personal email address.','email');
                    if(DB::table('participants as p')->join('registrations as r','r.id','=','p.registration_id')->where('r.congress_edition_id',$e->id)->whereIn('r.status',['pending','on_hold','approved'])->where('p.status','active')->whereRaw('lower(btrim(p.email)) = ?',[$memberEmail])->exists())$this->fail('An attendee email is already used in another registration. Contact the organizer.','email');
                }
                if ($roster) foreach ($members as $member) {
                    $duplicate=DB::table('registrations as r')->join('participants as p','p.registration_id','=','r.id')->where('r.congress_edition_id',$e->id)->whereIn('r.status',['pending','on_hold','approved'])->where('p.status','active')->where('p.normalized_name',self::normalize($member['full_name']));
                    if ($member['email']) $duplicate->where(fn($q)=>$q->whereRaw('lower(p.email) = ?',[mb_strtolower($member['email'])])->orWhere(fn($q)=>$q->whereNull('p.email')->where('r.institution_id',$institution->id)));
                    else $duplicate->where('r.institution_id',$institution->id);
                    if ($duplicate->exists()) $this->fail('Possible duplicate attendee: '.$member['full_name'].'. Contact the organizer.','roster');
                }
                if ($due > 0) {
                if (!$receipt || !$method) $this->fail('Upload your payment receipt.','receipt');
                $ref = self::reference((string)($data['payment_reference']??''));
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
                    [$mime,$ext]=RasterUploads::identify($bytes);
                }
                // New forms show the calculated fee rather than asking for an amount.
                // This remains a pending claim, not a verified payment transaction.
                $explicitAmount = filled($data['payment_amount'] ?? null);
                $amount=$explicitAmount ? self::centavos((string)$data['payment_amount']) : $due;
                $metadata['payment_claim_amount_source']=$explicitAmount?'registrant_reported':'calculated_fee';
                if ($amount < $due) $this->fail('The reported amount is less than the registration fee.','payment_amount');
                } elseif ($fee !== 0 || $receipt || filled($data['payment_reference']??null) || filled($data['payment_method_id']??null) || filled($data['payment_amount']??null)) {
                    $this->fail('Free registration does not require payment details or a receipt.','receipt');
                }
                $now=now();
                DB::table('registration_counters')->insertOrIgnore(['kind'=>$kind,'last_number'=>0,'created_at'=>$now,'updated_at'=>$now]);
                $counter=DB::table('registration_counters')->where('kind',$kind)->lockForUpdate()->first();
                $number=(int)$counter->last_number+1;
                DB::table('registration_counters')->where('kind',$kind)->update(['last_number'=>$number,'updated_at'=>$now]);
                $code=($roster?'ATT-BLK-':'ATT-IND-').str_pad((string)$number,6,'0',STR_PAD_LEFT);
                $id=DB::table('registrations')->insertGetId([
                    'public_id'=>$ticket['key'],'reference_code'=>$code,'congress_edition_id'=>$e->id,'edition_setting_id'=>$s->id,
                    'institution_id'=>$institution->id,'institution_name_snapshot'=>$institution->name,'institution_address_snapshot'=>isset($data['institution_address'])?trim($data['institution_address']):null,'kind'=>$kind,'source'=>$source,'status'=>'pending','encoded_by'=>$actor?->id,'internal_reason'=>$actor?($data['internal_category'].': '.trim($data['internal_reason'])):null,
                    'contact_name'=>$data['full_name'],'contact_email'=>$email,'contact_number'=>$data['contact_number'],
                    'representative_is_authorized'=>(bool)$roster,'additional_fields'=>$metadata?json_encode($metadata,JSON_THROW_ON_ERROR):null,'participant_count'=>$count,'paid_slots'=>$count-$free,'free_slots'=>$free,
                    'faculty_count_mode'=>'member_roles',
                    'declared_faculty_count'=>$roster?BulkRoster::faculty($members,$data['faculty_count']??null):($data['role']==='faculty'?1:0),
                    'unit_fee_centavos'=>$fee,'gross_centavos'=>$count*$fee,'discount_centavos'=>$free*$fee,'amount_due_centavos'=>$due,
                    'pricing_snapshot'=>json_encode(['setting_id'=>$s->id,'version'=>$s->version,'early_bird'=>$quote['early'],'fee_centavos'=>$fee,'free_slots'=>$free,'promotion_basis'=>$s->promo_basis],JSON_THROW_ON_ERROR),
                    'submitted_at'=>$now,'created_at'=>$now,'updated_at'=>$now,
                ]);
                foreach ($members as $i=>$member) {
                    $slot=$i+1;$isFree=$slot>$count-$free;
                    DB::table('participants')->insert(['public_id'=>(string)Str::uuid(),'participant_code'=>$code.'-'.str_pad((string)$slot,2,'0',STR_PAD_LEFT),'registration_id'=>$id,'slot_number'=>$slot,
                        'full_name'=>$member['full_name'],'normalized_name'=>self::normalize($member['full_name']),'email'=>$member['email']?mb_strtolower($member['email']):null,'contact_number'=>$member['contact_number'],
                        'role'=>$member['role'],'bulk_verification_required'=>(bool)$roster,'role_detail'=>$member['role_detail']??null,'education_level'=>$member['education_level']??null,'program'=>$member['program']??null,'year_level'=>$member['year_level']??null,'fee_class'=>$isFree?'free':'paid','slot_fee_centavos'=>$isFree?0:$fee,'created_at'=>$now,'updated_at'=>$now]);
                }
                if ($roster) {
                    $rosterBytes=file_get_contents($roster->getRealPath());$rosterPath='registration-rosters/'.Str::uuid().'.'.$format;
                    if (!Storage::disk('local')->put($rosterPath,$rosterBytes)) $this->fail('Roster storage failed.','roster');
                    DB::table('registration_files')->insert(['public_id'=>(string)Str::uuid(),'registration_id'=>$id,'kind'=>'roster','disk'=>'local','storage_path'=>$rosterPath,'original_name'=>Str::limit(basename($roster->getClientOriginalName()),200,''),'mime_type'=>match($format){'xlsx'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','ods'=>'application/vnd.oasis.opendocument.spreadsheet','tsv','txt'=>'text/tab-separated-values',default=>'text/csv'},'size_bytes'=>strlen($rosterBytes),'sha256'=>hash('sha256',$rosterBytes),'uploaded_by'=>$actor?->id,'uploaded_at'=>$now]);
                }
                if ($due > 0) {
                $path='registration-receipts/'.Str::uuid().'.'.$ext;
                if (!Storage::disk('local')->put($path,$bytes)) $this->fail('Receipt storage failed. Please try again.','receipt');
                $file=DB::table('registration_files')->insertGetId(['public_id'=>(string)Str::uuid(),'registration_id'=>$id,'kind'=>'receipt',
                    'disk'=>'local','storage_path'=>$path,'original_name'=>Str::limit(basename($receipt->getClientOriginalName()),200,''),
                    'mime_type'=>$mime,'size_bytes'=>$size,'sha256'=>hash('sha256',$bytes),'uploaded_by'=>$actor?->id,'uploaded_at'=>$now]);
                DB::table('payment_claims')->insert(['public_id'=>(string)Str::uuid(),'registration_id'=>$id,'edition_payment_method_id'=>$method->id,
                    'receipt_file_id'=>$file,'submitted_reference'=>$data['payment_reference'],'normalized_reference'=>$ref,
                    'submitted_amount_centavos'=>$amount,'status'=>'pending','submitted_at'=>$now,'created_at'=>$now,'updated_at'=>$now]);
                }
                $evidenceId=null;
                if ($actor) {
                    $evidencePath='registration-internal-evidence/'.Str::uuid().'.pdf';
                    if (!Storage::disk('local')->put($evidencePath,$evidenceBytes)) $this->fail('Evidence storage failed.','evidence');
                    $evidenceId=DB::table('registration_files')->insertGetId(['public_id'=>(string)Str::uuid(),'registration_id'=>$id,'kind'=>'internal_evidence','disk'=>'local','storage_path'=>$evidencePath,'original_name'=>Str::limit(basename($evidence->getClientOriginalName()),200,''),'mime_type'=>'application/pdf','size_bytes'=>strlen($evidenceBytes),'sha256'=>hash('sha256',$evidenceBytes),'uploaded_by'=>$actor->id,'uploaded_at'=>$now]);
                }
                DB::table('privacy_acknowledgments')->insert(['public_id'=>(string)Str::uuid(),'privacy_policy_id'=>($roster?$c['representative']:$c['privacy'])->id,
                    'subject_reference'=>$ticket['key'],'congress_edition_id'=>$e->id,'context'=>$actor?'internal_registration':$kind.'_registration','method'=>$actor?'documented':'online','evidence_path'=>$evidencePath,'recorded_by'=>$actor?->id,
                    'policy_content_hash'=>($roster?$c['representative']:$c['privacy'])->content_hash,'acknowledged_at'=>$ackTime??$now->setTimestamp($ticket['at']),'created_at'=>$now]);
                foreach (['registration_terms'=>$s->registration_terms,'no_refund'=>$s->no_refund_policy] as $kind=>$content) {
                    DB::table('registration_policy_acknowledgments')->insert(['registration_id'=>$id,'edition_setting_id'=>$s->id,
                        'policy_type'=>$kind,'policy_content_hash'=>hash('sha256',$content),'acknowledged_by_name'=>$data['full_name'],
                        'signer_capacity'=>$roster?'authorized_representative':'participant','method'=>$actor?'documented':'online','evidence_file_id'=>$evidenceId,'recorded_by'=>$actor?->id,'acknowledged_at'=>$ackTime??$now->setTimestamp($ticket['at']),'created_at'=>$now]);
                }
                DB::table('audit_logs')->insert(['public_id'=>(string)Str::uuid(),'congress_edition_id'=>$e->id,'actor_type'=>$actor?'personnel':'public','actor_user_id'=>$actor?->id,'actor_role'=>$actor?'registration_committee':null,'reason'=>$actor?trim($data['internal_reason']):null,
                    'module'=>'registration','action'=>'registration.submitted','subject_type'=>'registration','subject_id'=>(string)$id,'result'=>'success','occurred_at'=>$now]);
                $registration=DB::table('registrations')->where('id',$id)->sole();
                if($roster)foreach(DB::table('participants')->where('registration_id',$id)->orderBy('id')->get() as $member)
                    app(BulkMemberVerification::class)->invite($registration,$member,$actor?->id);
                return $registration;
            });
        } catch (Throwable $ex) {
            if ($path) Storage::disk('local')->delete($path);
            if ($rosterPath) Storage::disk('local')->delete($rosterPath);
            if ($evidencePath) Storage::disk('local')->delete($evidencePath);
            throw $ex;
        }
    }
}
