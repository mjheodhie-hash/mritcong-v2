<?php
namespace App\Jobs;

use App\Services\CongressDelivery;
use App\Services\BrevoDeliveryDelay;
use App\Services\DeliveryTransport;
use App\Services\QaMailPolicy;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

final class SendCongressDelivery implements ShouldQueue
{
    use Queueable;
    // Queue releases are not provider attempts. The outbox lease still permits only one actual send.
    public int $tries=0;
    public int $maxExceptions=1;
    public bool $failOnTimeout=true;
    public function retryUntil(): \DateTimeInterface {return now()->addDays(8);}
    public int $timeout=60;
    public function __construct(public int $messageId){}
    public function handle(CongressDelivery $service, ?BrevoDeliveryDelay $delay=null): void
    {
        if(!$service->ready())return;
        $delay ??= app(BrevoDeliveryDelay::class);
        $claimed=DB::transaction(function()use($service,$delay){
            $q=DB::table('email_messages')->where('id',$this->messageId)->whereIn('kind',['registration_approved','certificate_issued','password_reset','registration_rejected','competition_approved','competition_rejected', 'email_verification']);
            $snapshot=$q->first();if(!$snapshot)return null;
            $edition=DB::table('congress_editions')->where('id',$snapshot->congress_edition_id)->lockForUpdate()->first();
            $m=$q->lockForUpdate()->first();if(!$m||$m->status!=='pending'||\Carbon\CarbonImmutable::parse($m->available_at)->isFuture()||!QaMailPolicy::permitsMessage($m,$edition))return null;
            try{$content=$service->content($m);}catch(\Throwable){$content=null;}
            if(!$content){$q->update(['status'=>'cancelled','cancelled_at'=>now(),'last_error_code'=>'credential_or_configuration_invalid','payload_ciphertext'=>null,'payload_purged_at'=>now(),'updated_at'=>now()]);return null;}
            // Content was checked while locked. Keep the encrypted payload and do not create a provider attempt yet.
            if(($seconds=$delay->seconds($m))>0){
                $q->update(['last_error_code'=>'brevo_budget_deferred','updated_at'=>now()]);
                return ['delay'=>$seconds];
            }
            $lease=(string)Str::uuid();$q->update(['status'=>'sending','lease_token'=>$lease,'lease_expires_at'=>now()->addSeconds(120),'attempt_count'=>1,'last_error_code'=>null,'updated_at'=>now()]);
            DB::table('email_delivery_attempts')->insert(['public_id'=>(string)Str::uuid(),'email_message_id'=>$m->id,'attempt_number'=>1,'provider'=>DeliveryTransport::provider(),'status'=>'started','started_at'=>now(),'created_at'=>now()]);
            return [$m,$lease,$content];
        });
        if(!$claimed)return;
        if(isset($claimed['delay'])){$this->release($claimed['delay']);return;}
        [$m,$lease,$content]=$claimed;$status='uncertain';$code=DeliveryTransport::provider().'_outcome_unknown';$providerMessageId=null;
        try{
            // Recheck after releasing database locks; never hold a transaction across a provider request.
            if(!$service->ready()||!QaMailPolicy::permitsMessage($m,DB::table('congress_editions')->where('id',$m->congress_edition_id)->first())||!($content=$service->content($m))){$status='cancelled';$code='credential_or_configuration_invalid';}
            else{
                if(DeliveryTransport::provider()==='smtp')config(['mail.mailers.smtp.timeout'=>30]);
                $callback=function($mail)use($m,$content){$mail->from($m->sender_email,$m->sender_name)->to($m->recipient_email,$m->recipient_name)->subject($content['subject']);if(isset($content['bytes'],$content['name'],$content['mime']))$mail->attachData($content['bytes'],$content['name'],['mime'=>$content['mime']]);};
                if (isset($content['html'])) {
                    $sent=Mail::mailer(DeliveryTransport::provider())->html($content['html'],function($mail)use($callback,$content){$callback($mail);$mail->getSymfonyMessage()->text($content['body']);});
                } else $sent=Mail::mailer(DeliveryTransport::provider())->raw($content['body'],$callback);
                if($sent!==null){$status='accepted';$code=null;if(DeliveryTransport::provider() === 'brevo')$providerMessageId=$sent->getMessageId();}
            }
        }catch(\App\Mail\BrevoBudgetBlocked){$status='cancelled';$code='brevo_budget_blocked';}catch(\Throwable){/* A transport failure may occur after acceptance. Never retry automatically. */}
        DB::transaction(function()use($m,$lease,$status,$code,$providerMessageId){
            $q=DB::table('email_messages')->where('id',$m->id)->where('status','sending')->where('lease_token',$lease);
            if(!$q->lockForUpdate()->first())return;
            $values=['status'=>$status,'last_error_code'=>$code,'lease_token'=>null,'lease_expires_at'=>null,'payload_ciphertext'=>null,'payload_purged_at'=>now(),'updated_at'=>now()];
            if(in_array($status,['accepted','cancelled'],true))$values[$status.'_at']=now();$q->update($values);
            DB::table('email_delivery_attempts')->where('email_message_id',$m->id)->where('attempt_number',1)->where('status','started')->update(['status'=>$status==='cancelled'?'failed':$status,'finished_at'=>now(),'error_code'=>$code,'retryable'=>false,'provider_message_id'=>$providerMessageId]);
        });
    }
}
