<?php
namespace App\Jobs;

use App\Services\DeliveryTransport;
use App\Services\EmailPresentation;
use App\Services\EvaluationEmailAccess;
use App\Services\RegistrationEmailVerification;
use App\Services\SystemCustomization;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/** Separate encrypted job: no attendee or account exists yet. Never retry an ambiguous send. */
final class SendRegistrationVerification implements ShouldQueue,ShouldBeEncrypted
{
    use Queueable;
    public int $tries=1;
    public int $timeout=60;
    public function __construct(public string $ticketKey,public string $requestId,public string $code){}
    public function handle(): void
    {
        $row=DB::transaction(function(){
            $q=DB::table('registration_email_verifications')->where('ticket_key',$this->ticketKey);$row=$q->lockForUpdate()->first();
            if(!$row||$row->request_id!==$this->requestId||$row->verified_at||$row->send_claimed_at||!$row->code_hash||CarbonImmutable::parse($row->expires_at)->lte(now())||!hash_equals($row->code_hash,RegistrationEmailVerification::digest($row->ticket_key,$row->email,$this->code)))return null;
            $e=DB::table('congress_editions')->where('id',$row->congress_edition_id)->first();
            if(!$e||!$e->is_current||$e->status!=='published'||!RegistrationEmailVerification::allowed($e,$row->email,$row->requested_at))return null;
            if($row->kind===EvaluationEmailAccess::KIND&&!EvaluationEmailAccess::matches($e,$row))return null;
            if($row->kind==='tracking' && (int)(app(\App\Services\RegistrationPrivacy::class)->resolve((int)$e->id,'participant')?->id??0)!==(int)$row->tracking_policy_id)return null;
            $q->update(['send_claimed_at'=>now(),'updated_at'=>now()]);return $row;
        });
        if(!$row)return;
        try {
            $current=DB::table('registration_email_verifications')->where('ticket_key',$row->ticket_key)->first();
            $e=DB::table('congress_editions')->where('id',$row->congress_edition_id)->first();
            if(!$current||$current->request_id!==$this->requestId||$current->verified_at||!$current->code_hash||!hash_equals($row->code_hash,$current->code_hash)||!$e||!$e->is_current||$e->status!=='published'||CarbonImmutable::parse($current->expires_at)->lte(now())||!RegistrationEmailVerification::allowed($e,$row->email,$row->requested_at))return;
            if($current->kind===EvaluationEmailAccess::KIND&&!EvaluationEmailAccess::matches($e,$current))return;
            if($current->kind==='tracking' && (int)(app(\App\Services\RegistrationPrivacy::class)->resolve((int)$e->id,'participant')?->id??0)!==(int)$current->tracking_policy_id)return;
            if(DeliveryTransport::provider()==='smtp')config(['mail.mailers.smtp.timeout'=>30]);
            $content=['subject'=>'Verify your MRITCONG registration email','body'=>"Your registration verification code is: {$this->code}\n\nThis code expires 10 minutes after it was requested. Enter it on your registration page. If you did not request this code, ignore this email."];
            if($row->kind===EvaluationEmailAccess::KIND)$content=['subject'=>'Verify your MRITCONG evaluation email','body'=>"Your evaluation verification code is: {$this->code}\n\nEnter it on the official evaluation page within 10 minutes. If you did not request it, ignore this email. Do not share the code."];
            if($row->kind==='tracking')$content=['subject'=>'Verify your MRITCONG status lookup','body'=>"Your registration tracking code is: {$this->code}\n\nEnter it on the Track Registration page within 10 minutes. If you did not request it, ignore this email. Do not share this code."];
            $custom=app(SystemCustomization::class);$message=(object)['kind'=>RegistrationEmailVerification::templateKind($row->kind),'congress_edition_id'=>$row->congress_edition_id,'email_template_version_id'=>$row->email_template_version_id,'sender_name'=>$row->sender_name];
            $content=$custom->renderMail($message,$content,SystemCustomization::mailValues($e,''));if(!$content)return;
            $callback=fn($mail)=>$mail->from(config('mail.from.address'),$row->sender_name)->to($row->email)->subject($content['subject']);
            $html=$content['html']??EmailPresentation::plain($content['subject'],$content['body']);
            Mail::mailer(DeliveryTransport::provider())->html($html,function($mail)use($callback,$content){$callback($mail);$mail->getSymfonyMessage()->text($content['body']);});
        }catch(\Throwable){ /* No automatic repeat: the guest can request a fresh code. */ }
    }
}
