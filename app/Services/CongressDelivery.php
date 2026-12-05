<?php
namespace App\Services;

use App\Jobs\SendCongressDelivery;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** The transaction creates an outbox record; only the worker can send it. */
final class CongressDelivery
{
    public function ready(): bool
    {
        $url=parse_url((string)config('app.url'))?:[];$host=strtolower($url['host']??'');
        return config('mritcong-delivery.enabled')===true && config('app.debug')===false
            && ($url['scheme']??'')==='https' && str_contains($host,'.') && !filter_var($host,FILTER_VALIDATE_IP)
            && !preg_match('/\.(?:local|localhost|test|invalid|example|internal)$/',$host)
            && !isset($url['user']) && !isset($url['pass']) && !isset($url['query']) && !isset($url['fragment'])
            && in_array($url['path']??'',['','/'],true)
            && DeliveryTransport::configured() && QaMailPolicy::currentEditionAllowed()
            && config('queue.default')==='database' && (int)config('queue.connections.database.retry_after')>60;
    }
    public function queue(int $id): void
    {
        try {
            if (!QaMailPolicy::permitsDispatch($id)) return;
            $job = new SendCongressDelivery($id);
            if (QaMailPolicy::enforced()) $job->onQueue(QaMailPolicy::QUEUE);
            \Illuminate\Support\Facades\Bus::dispatch($job);
        } catch (\Throwable) { /* Durable pending record remains recoverable. */ }
    }
    private function record(array $data): void
    {
        $now=now();$data['email_template_version_id']=app(SystemCustomization::class)->templateId($data['kind'],(int)$data['congress_edition_id']);
        $sender=app(SystemCustomization::class)->senderName($data['kind'],(int)$data['congress_edition_id'],$data['email_template_version_id']);
        // Record an explicit cancellation rather than a misleading pending email for a non-QA recipient.
        if (QaMailPolicy::enforced() && !QaMailPolicy::permitsMessage((object) ($data + ['created_at' => $now]), DB::table('congress_editions')->where('id', $data['congress_edition_id'])->first())) {
            DB::table('email_messages')->insert($data + [
                'public_id'=>(string)Str::uuid(),'sender_email'=>config('mail.from.address'),'sender_name'=>$sender,
                'payload_ciphertext'=>null,'payload_purged_at'=>$now,'status'=>'cancelled','cancelled_at'=>$now,'last_error_code'=>'qa_scope_blocked',
                'available_at'=>$now,'expires_at'=>$now->copy()->addDays(7),'max_attempts'=>1,'created_at'=>$now,'updated_at'=>$now,
            ]);
            return;
        }
        $id=DB::table('email_messages')->insertGetId($data+[
            'public_id'=>(string)Str::uuid(),'sender_email'=>config('mail.from.address'),'sender_name'=>$sender,
            'payload_ciphertext'=>Crypt::encryptString(json_encode(['reference'=>$data['idempotency_key']],JSON_THROW_ON_ERROR)),
            'status'=>'pending','available_at'=>$now,'expires_at'=>$now->copy()->addDays(7),'max_attempts'=>1,'created_at'=>$now,'updated_at'=>$now,
        ]);
        DB::afterCommit(fn()=> $this->queue($id));
    }
    public function ticket(object $r,int $actor): void
    {
        $q=DB::table('qr_credentials')->where('registration_id',$r->id)->whereNull('revoked_at')->sole();
        $this->record(['idempotency_key'=>hash('sha256','ticket|'.$q->id),'kind'=>'registration_approved','congress_edition_id'=>$r->congress_edition_id,'registration_id'=>$r->id,
            'qr_credential_id'=>$q->id,'recipient_type'=>$r->kind==='bulk'?'representative':'individual','recipient_email'=>$r->contact_email,'recipient_name'=>$r->contact_name,'requested_by'=>$actor]);
    }
    public function certificate(int $id,int $actor): void
    {
        $c=DB::table('certificates')->where('id',$id)->sole();$p=DB::table('participants')->where('id',$c->participant_id)->sole();
        // Never send a member's certificate to a representative without a verified individual destination.
        if(!filter_var($p->email,FILTER_VALIDATE_EMAIL))return;
        $this->record(['idempotency_key'=>hash('sha256','certificate|'.$id),'kind'=>'certificate_issued','congress_edition_id'=>$c->congress_edition_id,'registration_id'=>$c->registration_id,
            'participant_id'=>$p->id,'occupant_version'=>$c->occupant_version,'certificate_id'=>$id,'recipient_type'=>'member','recipient_email'=>$p->email,'recipient_name'=>$p->full_name,'requested_by'=>$actor]);
    }
    /** Re-resolve recipient, live credential and evidence before claiming/sending. No arbitrary addresses or paths. */
    public function content(object $m): ?array
    {
        $e=DB::table('congress_editions')->where('id',$m->congress_edition_id)->where('status','published')->where('is_current',true)->first();
        $s=$e?DB::table('edition_settings')->where('congress_edition_id',$e->id)->where('status','published')->first():null;
        $r=DB::table('registrations')->where('id',$m->registration_id)->where('congress_edition_id',$m->congress_edition_id)->where('status','approved')->first();
        if(!$s||!$r||$m->sender_email!==config('mail.from.address')||$m->sender_name!==app(SystemCustomization::class)->senderName($m->kind,(int)$m->congress_edition_id,$m->email_template_version_id)||!filter_var($m->recipient_email,FILTER_VALIDATE_EMAIL)||\Carbon\CarbonImmutable::parse($m->expires_at)->lte(now()))return null;
        $payload=json_decode(Crypt::decryptString($m->payload_ciphertext),true,512,JSON_THROW_ON_ERROR);
        if(($payload['reference']??null)!==$m->idempotency_key)return null;
        if($m->kind==='registration_approved'){
            if(!$s->approval_email_enabled||$m->recipient_email!==$r->contact_email||$m->recipient_type!==($r->kind==='bulk'?'representative':'individual'))return null;
            $q=DB::table('qr_credentials')->where('id',$m->qr_credential_id)->where('registration_id',$r->id)->whereNull('revoked_at')->first();
            $ticket=app(IndividualAttendance::class)->ticket($e,$r->id);
            if(!$q||!$ticket||!hash_equals($q->token_hash,$ticket->token_hash))return null;
            $token=Crypt::decryptString($ticket->token_ciphertext);if(!hash_equals($q->token_hash,hash('sha256',$token)))return null;
            return app(SystemCustomization::class)->renderMail($m,['subject'=>'MRITCONG registration approved','body'=>"Your registration for {$e->title} has been approved.\nReference: {$r->reference_code}\nPresent the attached private QR code to the registration committee. Do not post it publicly.",
                'bytes'=>TicketQr::png($token),'name'=>$r->reference_code.'.png','mime'=>'image/png'],SystemCustomization::mailValues($e,$r->contact_name)+['registration_reference'=>$r->reference_code]);
        }
        if($m->kind!=='certificate_issued'||!$s->certificate_delivery_enabled||!$s->certificate_generation_enabled)return null;
        $c=DB::table('certificates')->where('id',$m->certificate_id)->where('registration_id',$r->id)->where('participant_id',$m->participant_id)->where('occupant_version',$m->occupant_version)->where('status','issued')->whereNull('revoked_at')->first();
        $p=$c?DB::table('participants')->where('id',$c->participant_id)->where('registration_id',$r->id)->where('occupant_version',$c->occupant_version)->where('status','active')->first():null;
        if(!$p||$p->email!==$m->recipient_email||$c->recipient_name!==$p->full_name||$c->disk!=='local'||!preg_match('/\Acertificates\/[a-f0-9-]{36}\.pdf\z/D',$c->storage_path))return null;
        $valid=DB::table('evaluation_submissions as s')->join('attendance_records as a','a.id','=','s.attendance_record_id')->where('s.id',$c->evaluation_submission_id)->where('s.participant_id',$p->id)->where('s.registration_id',$r->id)->where('s.occupant_version',$p->occupant_version)->whereColumn('a.occupant_version','s.occupant_version')->whereNull('s.voided_at')->whereNull('a.voided_at')->exists();
        if(!$valid||!Storage::disk('local')->exists($c->storage_path))return null;
        $bytes=Storage::disk('local')->get($c->storage_path);if(!is_string($bytes)||!hash_equals($c->file_sha256,hash('sha256',$bytes)))return null;
        return app(SystemCustomization::class)->renderMail($m,['subject'=>'MRITCONG certificate of participation','body'=>"Your certificate for {$e->title} is attached.\nReference: {$c->reference_code}\nYou may verify its authenticity using the certificate verification page on the official system.",
            'bytes'=>$bytes,'name'=>$c->reference_code.'.pdf','mime'=>'application/pdf'],SystemCustomization::mailValues($e,$p->full_name)+['registration_reference'=>$r->reference_code,'certificate_reference'=>$c->reference_code]);
    }
}
