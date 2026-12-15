<?php
namespace App\Services;

use App\Jobs\SendRegistrationVerification;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** A verification proof is scoped to one privacy acknowledgment, congress and registration type. */
final class RegistrationEmailVerification
{
    public static function context(Request $r,string $kind): array
    {
        abort_unless(in_array($kind,['individual','bulk','competition'],true),404);
        $ticket=$r->session()->get('mritcong.'.$kind.'.agreement');
        $e=DB::table('congress_editions')->where('status','published')->where('is_current',true)->first();
        abort_unless($e && is_array($ticket) && Str::isUuid($ticket['key']??'') && (int)($ticket['edition']??0)===(int)$e->id && isset($ticket['revision'],$ticket['at']) && $ticket['at']<=now()->timestamp && now()->timestamp<=($ticket['expires']??($ticket['at']+7200)),409,'Read and accept the current registration policies first.');
        if($kind==='competition') abort_unless(app(\App\Http\Controllers\CompetitionController::class)->verificationRevision($e,$ticket),409,'The registration policies changed. Start registration again.');
        else { $c=app(IndividualRegistration::class)->configuration(false,$kind);abort_unless($c && app(IndividualRegistration::class)->validTicket($ticket,$c),409,'The registration policies changed. Start registration again.'); }
        return [$ticket,$e];
    }
    private static function publicRegistrationCurrent(object $edition, array $ticket, string $kind): bool
    {
        if ((int)($ticket['edition']??0)!==(int)$edition->id || !WorkflowInput::withinLifetime($ticket['at']??null,now()->timestamp,7200)) return false;
        if ($kind==='competition') {
            return is_int($ticket['expires']??null) && $ticket['expires']>=now()->timestamp
                && app(\App\Http\Controllers\CompetitionController::class)->verificationRevision($edition,$ticket);
        }
        $c=app(IndividualRegistration::class)->configuration(false,$kind);
        return $c && (int)$c['edition']->id===(int)$edition->id && app(IndividualRegistration::class)->validTicket($ticket,$c);
    }

    public static function proof(?array $ticket,?object $e,string $kind): ?object
    {
        if(!$ticket||!$e||(int)($ticket['edition']??0)!==(int)$e->id||!isset($ticket['key'],$ticket['revision']))return null;
        return DB::table('registration_email_verifications')->where('ticket_key',$ticket['key'])->where('congress_edition_id',$e->id)->where('kind',$kind)->where('revision',$ticket['revision'])->whereNotNull('verified_at')->first();
    }
    public static function requireEmail(?array $ticket,?object $e,string $kind,string $email): void
    {
        $proof=self::proof($ticket,$e,$kind);
        if(!$proof||!hash_equals($proof->email,self::normalize($email)))throw ValidationException::withMessages(['email'=>'Verify the email address before submitting registration.']);
    }
    public static function templateKind(string $kind): string {return match($kind){EvaluationEmailAccess::KIND=>'evaluation_email_verification','tracking'=>'tracking_email_verification',default=>'registration_email_verification'};}
    public static function normalize(string $email): string {return strtolower(trim($email));}
    public static function digest(string $key,string $email,string $code): string {return hash_hmac('sha256',$key.'|'.$email.'|'.$code,(string)config('app.key'));}
    public static function allowed(object $e,string $email,$at): bool
    {
        return app(CongressDelivery::class)->ready() && (!QaMailPolicy::enforced()||QaMailPolicy::current()->allowsRegistrationVerification($e,$email,$at));
    }
    public function request(array $ticket,object $edition,string $kind,string $email): void
    {
        $email=self::normalize($email);
        if(!filter_var($email,FILTER_VALIDATE_EMAIL))throw ValidationException::withMessages(['email'=>'Enter a valid email address.']);
        if(!self::allowed($edition,$email,now()))throw ValidationException::withMessages(['email'=>'Email verification is currently unavailable for this address. Contact the organizer if you need help.']);
        if(app()->isProduction()) {
            try {$available=BrevoSendBudget::operational()->available(time());}catch(\Throwable){$available=false;}
            if(!$available)throw ValidationException::withMessages(['email'=>'The email sending limit has been reached or email is temporarily unavailable. Please try again later or contact the organizer.']);
        }
        DB::transaction(function()use($ticket,$edition,$kind,$email){
            $e=DB::table('congress_editions')->where('id',$edition->id)->lockForUpdate()->first();
            abort_unless($e && $e->status==='published' && $e->is_current && self::allowed($e,$email,now()),409,'Email verification is currently unavailable.');
            if(in_array($kind,['individual','bulk','competition'],true) && !self::publicRegistrationCurrent($e,$ticket,$kind)) throw ValidationException::withMessages(['email'=>'Registration changed or closed. Start registration again.']);
            if($kind===EvaluationEmailAccess::KIND){
                $p=EvaluationEmailAccess::candidate($e,$email);
                if(!$p || (int)$p->id!==(int)($ticket['participant_id']??0) || (int)$p->occupant_version!==(int)($ticket['occupant_version']??0) || !hash_equals(EvaluationEmailAccess::revision($e,$p),$ticket['revision']))throw ValidationException::withMessages(['email'=>'Evaluation access is unavailable.']);
            }
            if($kind==='tracking' && (int)(app(RegistrationPrivacy::class)->resolve((int)$e->id,'participant')?->id??0)!==(int)($ticket['policy_id']??-1))throw ValidationException::withMessages(['email'=>'The privacy notice changed. Start a new lookup.']);
            $q=DB::table('registration_email_verifications')->where('ticket_key',$ticket['key']);$old=$q->lockForUpdate()->first();
            if($old && ($old->verified_at || (int)$old->requests>=3 || CarbonImmutable::parse($old->requested_at)->gt(now()->subMinute())))throw ValidationException::withMessages(['email'=>'Please wait at least 60 seconds between requests. A maximum of three codes is allowed per registration.']);
            $limit=($kind===EvaluationEmailAccess::KIND?'evaluation-email:':'registration-email:').hash_hmac('sha256',$email,(string)config('app.key'));
            if(RateLimiter::tooManyAttempts($limit,3))throw ValidationException::withMessages(['email'=>'Too many email verification requests. Try again later.']);
            do{$code=str_pad((string)random_int(0,999999),6,'0',STR_PAD_LEFT);}while($old&&$old->code_hash&&hash_equals($old->code_hash,self::digest($ticket['key'],$old->email,$code)));
            $requestId=(string)Str::uuid();$custom=app(SystemCustomization::class);$templateKind=self::templateKind($kind);$template=$custom->templateId($templateKind,(int)$e->id);
            $values=['email'=>$email,'request_id'=>$requestId,'email_template_version_id'=>$template,'sender_name'=>$custom->senderName($templateKind,(int)$e->id,$template),'code_hash'=>self::digest($ticket['key'],$email,$code),'attempts'=>0,'requests'=>(int)($old->requests??0)+1,'requested_at'=>now(),'expires_at'=>now()->addMinutes(10),'send_claimed_at'=>null,'updated_at'=>now()];
            if($kind===EvaluationEmailAccess::KIND)$values+=['participant_id'=>$ticket['participant_id'],'occupant_version'=>$ticket['occupant_version']];
            if($kind==='tracking')$values+=['tracking_policy_id'=>$ticket['policy_id'],'tracking_acknowledged_at'=>CarbonImmutable::createFromTimestampUTC($ticket['acknowledged_at'])];
            if($old)$q->update($values);else DB::table('registration_email_verifications')->insert($values+['ticket_key'=>$ticket['key'],'congress_edition_id'=>$e->id,'kind'=>$kind,'revision'=>$ticket['revision'],'created_at'=>now()]);
            RateLimiter::hit($limit,86400);
            $job=new SendRegistrationVerification($ticket['key'],$requestId,$code);
            if(QaMailPolicy::enforced())$job->onQueue(QaMailPolicy::queueName());
            Bus::dispatch($job);
        });
    }
    public function verify(array $ticket,object $edition,string $kind,string $code): bool
    {
        if (!preg_match('/\A[0-9]{6}\z/D',$code)) return false;
        return DB::transaction(function()use($ticket,$edition,$kind,$code){
            // Same edition -> verification lock order as request; recheck scope after acquiring the lock.
            $e=DB::table('congress_editions')->where('id',$edition->id)->where('status','published')->where('is_current',true)->lockForUpdate()->first();
            if (!$e) return false;
            if (in_array($kind,['individual','bulk','competition'],true) && !self::publicRegistrationCurrent($e,$ticket,$kind)) return false;
            if ($kind==='tracking' && (int)(app(RegistrationPrivacy::class)->resolve((int)$e->id,'participant')?->id??0)!==(int)($ticket['policy_id']??-1)) return false;
            $q=DB::table('registration_email_verifications')->where('ticket_key',$ticket['key'])->where('congress_edition_id',$edition->id)->where('kind',$kind)->where('revision',$ticket['revision']);
            $row=$q->lockForUpdate()->first();
            if(!$row||$row->verified_at||!$row->code_hash||$row->attempts>=5||CarbonImmutable::parse($row->expires_at)->lte(now()))return false;
            if ($kind===EvaluationEmailAccess::KIND && !EvaluationEmailAccess::matches($e,$row)) return false;
            if(!hash_equals($row->code_hash,self::digest($row->ticket_key,$row->email,$code))){$q->update(['attempts'=>$row->attempts+1,'updated_at'=>now()]);return false;}
            $q->update(['verified_at'=>now(),'code_hash'=>null,'updated_at'=>now()]);return true;
        });
    }
}
