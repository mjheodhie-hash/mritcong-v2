<?php

namespace App\Http\Controllers;

use App\Services\RegistrationEmailVerification as Verification;
use App\Services\RegistrationPrivacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use App\Services\IndividualRegistration;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Current-edition tracking. A reference is not an authentication credential. */
final class RegistrationTrackingController extends Controller
{
    private const SESSION = 'mritcong.tracking';
    private const KIND = 'tracking';
    private const PATH = '/track-registration';

    private function context(): array
    {
        $edition = DB::table('congress_editions')->where('status','published')->where('is_current',true)->first();
        $policy = $edition ? app(RegistrationPrivacy::class)->resolve((int)$edition->id,'participant') : null;
        return [$edition,$policy];
    }

    private function policyRevision(object $edition, object $policy): string
    {
        return hash('sha256',implode('|',['tracking',$edition->id,$policy->id,$policy->content_hash]));
    }

    private function ticket(Request $request, ?object $edition, ?object $policy): ?array
    {
        $ticket = $request->session()->get(self::SESSION);
        if (!$edition || !$policy || !is_array($ticket) || !Str::isUuid($ticket['key']??'')
            || (int)($ticket['edition']??0)!==(int)$edition->id || (int)($ticket['expires']??0)<=now()->timestamp
            || !hash_equals($this->policyRevision($edition,$policy),(string)($ticket['policy_revision']??''))) {
            $request->session()->forget(self::SESSION);
            return null;
        }
        return $ticket;
    }

    public function show(Request $request)
    {
        [$edition,$policy] = $this->context();
        $ticket = $this->ticket($request,$edition,$policy);
        $proof = $ticket ? Verification::proof($ticket,$edition,self::KIND) : null;
        $verified = $proof && isset($ticket['reference'],$ticket['verified_until']) && $ticket['verified_until']>now()->timestamp;
        $requested = $ticket && isset($ticket['reference']) && !$verified;
        $result = $verified ? $this->lookup((int)$edition->id,$ticket['reference'],$proof->email) : null;
        return response()->view('public.registration-tracking',[
            'edition'=>$edition,'policy'=>$policy,'revision'=>$policy?$this->policyRevision($edition,$policy):null,
            'agreed'=>(bool)$ticket,'requested'=>(bool)$requested,'verified'=>(bool)$verified,'result'=>$result,
            'reference'=>$ticket['reference']??null,
            'paymentCorrection'=>$verified && $result ? $this->correctionClaim((int)$edition->id,$ticket['reference'],$proof->email) : null,
        ])->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer')->header('X-Frame-Options','DENY');
    }

    /** Only the verified registration contact, not an individual bulk member, may replace evidence. */
    private function correctionClaim(int $edition, string $reference, string $email, bool $lock=false): ?object
    {
        $query=DB::table('registrations')->where('congress_edition_id',$edition)->where('reference_code',$reference)
            ->whereRaw('lower(btrim(contact_email)) = ?',[$email])->where('source','public')
            ->where('status','on_hold')->where('amount_due_centavos','>',0);
        $registration=($lock?$query->lockForUpdate():$query)->first();
        if(!$registration || DB::table('payment_allocations')->where('registration_id',$registration->id)->exists())return null;
        $claims=DB::table('payment_claims')->where('registration_id',$registration->id)->where('status','<>','superseded');
        $current=($lock?$claims->lockForUpdate():$claims)->get();
        if($current->count()!==1 || $current->first()->status!=='on_hold')return null;
        $claim=$current->first();
        $method=DB::table('edition_payment_methods')->where('id',$claim->edition_payment_method_id)->where('edition_setting_id',$registration->edition_setting_id)->first();
        $setting=DB::table('edition_settings')->where('id',$registration->edition_setting_id)->first();
        if(!$method || !$setting || !DB::table('edition_settings')->where('congress_edition_id',$edition)->where('status','published')->where('payment_resubmission_enabled',true)->exists())return null;
        return (object)['id'=>$claim->id,'registration_id'=>$registration->id,'method_id'=>$method->id,
            'provider'=>$method->provider_name,'amount'=>$registration->amount_due_centavos,
            'max_bytes'=>min((int)$setting->receipt_max_bytes,5*1024*1024)];
    }

    public function resubmitPayment(Request $request)
    {
        [$edition,$policy]=$this->context();
        $ticket=$this->ticket($request,$edition,$policy);
        $proof=$ticket ? Verification::proof($ticket,$edition,self::KIND) : null;
        abort_unless($proof && isset($ticket['reference'],$ticket['verified_until']) && $ticket['verified_until']>now()->timestamp,403,'Verify your registered email first.');
        $v=$request->validate(['claim_id'=>'required|integer|min:1','payment_reference'=>'required|string|max:255','receipt'=>'required|file|max:5120']);
        $reference=IndividualRegistration::reference($v['payment_reference']);
        if($reference==='' || preg_match('/[\x00-\x1f\x7f]/u',$v['payment_reference']))throw ValidationException::withMessages(['payment_reference'=>'Enter a valid payment reference.']);
        $file=$request->file('receipt');
        $bytes=file_get_contents($file->getRealPath());$mime=$file->getMimeType();
        if($bytes===false || strlen($bytes)===0)throw ValidationException::withMessages(['receipt'=>'The receipt could not be read.']);
        if($mime==='application/pdf'){
            if(!str_starts_with($bytes,'%PDF-') || !str_contains(substr($bytes,-2048),'%%EOF'))throw ValidationException::withMessages(['receipt'=>'Upload a valid PDF.']);
            $ext='pdf';
        }else{
            [$mime,$ext]=\App\Services\RasterUploads::identify($bytes);
        }
        $path=null;
        try{
            DB::transaction(function()use($request,$edition,$ticket,$proof,$v,$reference,$file,$bytes,$mime,$ext,&$path){
                // Same edition -> registration lock order as staff payment review.
                $lockedEdition=DB::table('congress_editions')->where('id',$edition->id)->where('status','published')->where('is_current',true)->lockForUpdate()->first();
                abort_unless($lockedEdition,409,'The current congress changed. Start a new lookup.');
                $policy=app(RegistrationPrivacy::class)->resolve((int)$lockedEdition->id,'participant');
                abort_unless($this->ticket($request,$lockedEdition,$policy) && $ticket['verified_until']>now()->timestamp,409,'Your verification or privacy notice expired. Start a new lookup.');
                $claim=$this->correctionClaim((int)$edition->id,$ticket['reference'],$proof->email,true);
                abort_unless($claim && (int)$claim->id===(int)$v['claim_id'],409,'This payment is not available for correction. Reload your registration status.');
                if(strlen($bytes)>$claim->max_bytes)throw ValidationException::withMessages(['receipt'=>'The receipt exceeds the allowed file size.']);
                $now=now();$path='registration-receipts/'.Str::uuid().'.'.$ext;
                if(!Storage::disk('local')->put($path,$bytes))throw ValidationException::withMessages(['receipt'=>'Receipt storage failed. Please try again.']);
                $id=DB::table('registration_files')->insertGetId(['public_id'=>(string)Str::uuid(),'registration_id'=>$claim->registration_id,'kind'=>'receipt','disk'=>'local','storage_path'=>$path,'original_name'=>Str::limit(basename($file->getClientOriginalName()),200,''),'mime_type'=>$mime,'size_bytes'=>strlen($bytes),'sha256'=>hash('sha256',$bytes),'uploaded_at'=>$now]);
                DB::table('payment_claims')->where('id',$claim->id)->update(['status'=>'superseded','updated_at'=>$now]);
                $newId=DB::table('payment_claims')->insertGetId(['public_id'=>(string)Str::uuid(),'registration_id'=>$claim->registration_id,'edition_payment_method_id'=>$claim->method_id,'receipt_file_id'=>$id,'submitted_reference'=>$v['payment_reference'],'normalized_reference'=>$reference,'submitted_amount_centavos'=>$claim->amount,'previous_claim_id'=>$claim->id,'status'=>'pending','submitted_at'=>$now,'created_at'=>$now,'updated_at'=>$now]);
                DB::table('registrations')->where('id',$claim->registration_id)->update(['status'=>'pending','reviewed_by'=>null,'reviewed_at'=>null,'review_reason'=>null,'updated_at'=>$now]);
                DB::table('audit_logs')->insert(['public_id'=>(string)Str::uuid(),'congress_edition_id'=>$edition->id,'actor_type'=>'public','module'=>'registration','action'=>'payment.receipt_resubmitted','subject_type'=>'registration','subject_id'=>(string)$claim->registration_id,'result'=>'success','metadata'=>json_encode(['previous_claim_id'=>$claim->id,'new_claim_id'=>$newId,'verification_ticket_key'=>$proof->ticket_key],JSON_THROW_ON_ERROR),'occurred_at'=>$now]);
            });
        }catch(\Throwable $ex){if($path)Storage::disk('local')->delete($path);throw $ex;}
        return redirect(self::PATH,303)->with('tracking_notice','Updated payment receipt submitted. The organizer will review it again.');
    }

    public function acknowledge(Request $request)
    {
        [$edition,$policy] = $this->context();
        $v = $request->validate(['revision'=>'required|string|size:64','privacy'=>'accepted|required']);
        abort_unless($edition && $policy && hash_equals($this->policyRevision($edition,$policy),$v['revision']),409,'The privacy notice changed. Review it again.');
        $request->session()->put(self::SESSION,['key'=>(string)Str::uuid(),'edition'=>$edition->id,'policy_revision'=>$v['revision'],'revision'=>$v['revision'],'policy_id'=>(int)$policy->id,'acknowledged_at'=>now()->timestamp,'expires'=>now()->addMinutes(30)->timestamp]);
        return redirect(self::PATH,303);
    }

    public function requestCode(Request $request, Verification $service)
    {
        [$edition,$policy] = $this->context();
        $ticket = $this->ticket($request,$edition,$policy);
        abort_unless($ticket,409,'Read and acknowledge the privacy notice first.');
        abort_if(isset($ticket['verified_until']),409,'Start a new lookup.');
        $v = $request->validate(['reference'=>'required|string|max:64|regex:/\\A[A-Za-z0-9-]+\\z/D','email'=>'required|string|email:rfc|max:254']);
        $reference = strtoupper(trim($v['reference']));
        $email = Verification::normalize($v['email']);
        // The OTP is bound to the exact reference, purpose, edition and privacy notice.
        // Do not query registration records before verification: avoids reference enumeration.
        $revision = hash('sha256',$ticket['policy_revision'].'|'.$reference.'|'.$email);
        if (isset($ticket['reference']) && !hash_equals($ticket['revision'],$revision)) {
            throw ValidationException::withMessages(['reference'=>'Start a new lookup to change the reference or email address.']);
        }
        $ticket['reference'] = $reference;
        $ticket['revision'] = $revision;
        $service->request($ticket,$edition,self::KIND,$email);
        $request->session()->put(self::SESSION,$ticket);
        return redirect(self::PATH,303)->with('tracking_notice','Check your email for the verification code.');
    }

    public function verifyCode(Request $request, Verification $service)
    {
        [$edition,$policy] = $this->context();
        $ticket = $this->ticket($request,$edition,$policy);
        abort_unless($ticket && isset($ticket['reference']),409,'Request a verification code first.');
        $code = $request->input('code');
        if (!is_string($code) || !preg_match('/\\A[0-9]{6}\\z/D',$code) || !$service->verify($ticket,$edition,self::KIND,$code)) {
            if ($request->expectsJson()) return response()->json(['message'=>'Incorrect, expired or already used code.'],422);
            return redirect(self::PATH,303)->withErrors(['code'=>'Incorrect, expired or already used code.']);
        }
        $ticket['verified_until'] = now()->addMinutes(10)->timestamp;
        $request->session()->regenerate();
        $request->session()->put(self::SESSION,$ticket);
        return redirect(self::PATH,303);
    }

    public function restart(Request $request)
    {
        $request->session()->forget(self::SESSION);
        return redirect(self::PATH,303);
    }

    private function lookup(int $edition, string $reference, string $email): ?array
    {
        $base = DB::table('participants as p')->join('registrations as r','r.id','=','p.registration_id')
            ->leftJoin('attendee_identities as ai',function($j){$j->on('ai.participant_id','=','p.id')->on('ai.occupant_version','=','p.occupant_version');})
            ->where('r.congress_edition_id',$edition)->where('p.status','active')->whereRaw('lower(btrim(p.email)) = ?',[$email]);
        // A bulk member can use their own attendee code or the batch reference with their own email.
        $members = $base->where(fn($q)=>$q->where('ai.attendee_code',$reference)->orWhere(fn($q)=>$q->where('p.participant_code',$reference)->where('p.occupant_version',1))->orWhere('r.reference_code',$reference))
            ->limit(2)->get(['p.id','ai.attendee_code','p.occupant_version','r.id as registration_id','r.status','r.reference_code','p.bulk_verification_required','p.bulk_email_verified_at']);
        if ($members->count()===1) {
            $p=$members->first();
            $result=['type'=>'Congress registration','reference'=>$p->reference_code,'status'=>$p->status];
            if($p->bulk_verification_required && !$p->bulk_email_verified_at && in_array($p->status,['pending','on_hold','approved'],true))$result['status']='awaiting_email_verification';
            if ($p->status==='approved' && \App\Services\BulkMemberVerification::verified($p)) {
                $scope = fn(string $table)=>DB::table($table)->where('congress_edition_id',$edition)->where('registration_id',$p->registration_id)->where('participant_id',$p->id)->where('occupant_version',$p->occupant_version);
                $attendance = $scope('attendance_records')->whereNull('voided_at')->first();
                $evaluation = $attendance ? $scope('evaluation_submissions')->whereNull('voided_at')->where('attendance_record_id',$attendance->id)->first() : null;
                $certificate = $evaluation && $scope('certificates')->whereNull('revoked_at')->where('status','issued')->where('evaluation_submission_id',$evaluation->id)->exists();
                $result+=['attendee_code'=>$p->attendee_code,'attendance'=>(bool)$attendance,'evaluation'=>(bool)$evaluation,'certificate'=>(bool)$certificate];
            }
            return $result;
        }
        if ($members->count()>1) return null;
        // Representatives receive only batch status, never another member's personal information.
        $r = DB::table('registrations')->where('congress_edition_id',$edition)->where('reference_code',$reference)->whereRaw('lower(btrim(contact_email)) = ?',[$email])->where('kind','bulk')->first(['reference_code','status']);
        if ($r) return ['type'=>'Bulk registration','reference'=>$r->reference_code,'status'=>$r->status];
        // A competition ID is a membership, not an additional congress attendee.
        $member=DB::table('competition_attendee_identities as ci')->join('competition_members as m','m.id','=','ci.competition_member_id')
            ->join('competition_registrations as cr','cr.id','=','m.competition_registration_id')->join('attendee_identities as ai','ai.id','=','ci.attendee_identity_id')
            ->join('participants as p',function($j){$j->on('p.id','=','ai.participant_id')->on('p.occupant_version','=','ai.occupant_version');})
            ->join('registrations as r','r.id','=','p.registration_id')->where('ci.attendee_code',$reference)->where('cr.congress_edition_id',$edition)
            ->where('cr.status','approved')->where('r.status','approved')->whereColumn('r.congress_edition_id','cr.congress_edition_id')->whereColumn('m.participant_id','p.id')->whereColumn('m.occupant_version','p.occupant_version')->where('p.status','active')->whereNull('m.removed_at')->whereRaw('lower(btrim(p.email)) = ?',[$email])
            ->first(['cr.reference_code','cr.status','ci.attendee_code']);
        if($member)return ['type'=>'Competition membership','reference'=>$member->reference_code,'status'=>$member->status,'attendee_code'=>$member->attendee_code];
        $entry = DB::table('competition_registrations')->where('congress_edition_id',$edition)->where('reference_code',$reference)->whereRaw('lower(btrim(contact_email)) = ?',[$email])->first(['reference_code','status']);
        return $entry ? ['type'=>'Competition registration','reference'=>$entry->reference_code,'status'=>$entry->status] : null;
    }
}
