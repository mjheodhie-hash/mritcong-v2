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
            if (QaMailPolicy::enforced()) $job->onQueue(QaMailPolicy::queueName());
            \Illuminate\Support\Facades\Bus::dispatch($job);
        } catch (\Throwable) { /* Durable pending record remains recoverable. */ }
    }
    private function record(array $data, array $secret = []): void
    {
        $now=now();$data['email_template_version_id']=isset($secret['amendment_id'])?null:app(SystemCustomization::class)->templateId($data['kind'],(int)$data['congress_edition_id']);
        $sender=app(SystemCustomization::class)->senderName($data['kind'],(int)$data['congress_edition_id'],$data['email_template_version_id']);
        // Record an explicit cancellation rather than a misleading pending email for a non-QA recipient.
        if (QaMailPolicy::enforced() && !QaMailPolicy::permitsMessage((object) ($data + ['created_at' => $now]), DB::table('congress_editions')->where('id', $data['congress_edition_id'])->first())) {
            DB::table('email_messages')->insert($data + [
                'public_id'=>(string)Str::uuid(),'sender_email'=>config('mail.from.address'),'sender_name'=>$sender,
                'payload_ciphertext'=>null,'payload_purged_at'=>$now,'status'=>'cancelled','cancelled_at'=>$now,'last_error_code'=>QaMailPolicy::current()->operational()?'delivery_scope_blocked':'qa_scope_blocked',
                'available_at'=>$now,'expires_at'=>$now->copy()->addDays(7),'max_attempts'=>1,'created_at'=>$now,'updated_at'=>$now,
            ]);
            return;
        }
        $id=DB::table('email_messages')->insertGetId($data+[
            'public_id'=>(string)Str::uuid(),'sender_email'=>config('mail.from.address'),'sender_name'=>$sender,
            'payload_ciphertext'=>Crypt::encryptString(json_encode(['reference'=>$data['idempotency_key']]+$secret,JSON_THROW_ON_ERROR)),
            'status'=>'pending','available_at'=>$now,'expires_at'=>$now->copy()->addDays(7),'max_attempts'=>1,'created_at'=>$now,'updated_at'=>$now,
        ]);
        DB::afterCommit(fn()=> $this->queue($id));
    }
    public function bulkMemberInvitation(object $r,object $p,string $token,?int $actor): void
    {
        $this->record(['idempotency_key'=>hash('sha256','bulk-email|'.$p->id.'|'.$p->occupant_version.'|'.hash('sha256',$token)),
            'kind'=>'bulk_member_verification','congress_edition_id'=>$r->congress_edition_id,'registration_id'=>$r->id,
            'participant_id'=>$p->id,'occupant_version'=>$p->occupant_version,'recipient_type'=>'member',
            'recipient_email'=>$p->email,'recipient_name'=>$p->full_name,'requested_by'=>$actor],['token'=>$token]);
    }
    public function ticket(object $r,int $actor): void
    {
        $q=DB::table('qr_credentials')->where('registration_id',$r->id)->where('kind',$r->kind)->whereNull('revoked_at')->sole();
        $this->record(['idempotency_key'=>hash('sha256','ticket|'.$q->id),'kind'=>'registration_approved','congress_edition_id'=>$r->congress_edition_id,'registration_id'=>$r->id,
            'qr_credential_id'=>$q->id,'recipient_type'=>$r->kind==='bulk'?'representative':'individual','recipient_email'=>$r->contact_email,'recipient_name'=>$r->contact_name,'requested_by'=>$actor]+app(IndividualAttendance::class)->evaluationCodes($r,$actor));
        if($r->kind==='bulk'){
            foreach(DB::table('participants')->where('registration_id',$r->id)->where('status','active')->get() as $member){
                if(!$member->bulk_verification_required) $this->personalTicket($r,$member,$actor);
            }
        }
    }
    public function personalTicket(object $r,object $member,int $actor): void
    {
        abort_unless(BulkMemberVerification::eligible($r,$member),409,'Attendee email verification is required.');
        $q=DB::table('qr_credentials')->where('registration_id',$r->id)->where('participant_id',$member->id)
            ->where('occupant_version',$member->occupant_version)->whereNull('revoked_at')->sole();
        $this->record(['idempotency_key'=>hash('sha256','ticket|'.$q->id),'kind'=>'registration_approved','congress_edition_id'=>$r->congress_edition_id,'registration_id'=>$r->id,
            'participant_id'=>$member->id,'occupant_version'=>$member->occupant_version,'qr_credential_id'=>$q->id,
            'recipient_type'=>'member','recipient_email'=>$member->email,'recipient_name'=>$member->full_name,'requested_by'=>$actor]);
    }
    /** Explicit staff action under the current edition and participant locks. */
    public function retryAttendeeTicket(object $edition, object $r, object $member, int $actor, string $reason): void
    {
        abort_unless($this->ready() && ($member->bulk_verification_required || DB::table('edition_settings')->where('congress_edition_id',$edition->id)->where('status','published')->where('approval_email_enabled',true)->exists()),409,'Confirmation email delivery is not ready.');
        abort_unless($r->status==='approved' && $member->status==='active' && (int)$member->registration_id===(int)$r->id && (int)$r->congress_edition_id===(int)$edition->id,409,'This attendee is no longer eligible.');
        $ticket=app(IndividualAttendance::class)->personalTicket($edition,(int)$member->id);
        $email=$member->email;
        abort_unless($ticket && filter_var($email,FILTER_VALIDATE_EMAIL) && ($r->kind==='bulk' || ($r->kind==='individual' && $email===$r->contact_email)),409,'No current personal QR or eligible registered email is available.');
        abort_unless(QaMailPolicy::permitsMessage((object)['kind'=>'registration_approved','congress_edition_id'=>$edition->id,'recipient_email'=>$email,'created_at'=>now()],$edition),409,'This email is outside the allowed delivery scope.');
        $history=DB::table('email_messages')->where('kind','registration_approved')->where('registration_id',$r->id)->where('qr_credential_id',$ticket->id);
        $previous=(clone $history)->orderByDesc('id')->lockForUpdate()->first();
        if($previous){
            abort_unless(in_array($previous->status,['failed','bounced','cancelled'],true),409,'Only failed, bounced or cancelled emails can be retried. Accepted, pending and uncertain deliveries cannot be repeated.');
            abort_if((clone $history)->where('created_at','>',now()->subMinute())->exists() || (clone $history)->whereNotNull('resend_of_id')->where('created_at','>',now()->subDay())->count()>=3,429,'Wait before requesting another retry.');
        }
        $data=['idempotency_key'=>hash('sha256',$previous?'ticket-retry|'.$ticket->id.'|'.$previous->id:'ticket|'.$ticket->id),
            'kind'=>'registration_approved','congress_edition_id'=>$edition->id,'registration_id'=>$r->id,'qr_credential_id'=>$ticket->id,
            'recipient_type'=>$r->kind==='bulk'?'member':'individual','recipient_email'=>$email,'recipient_name'=>$member->full_name,'requested_by'=>$actor];
        if($r->kind==='bulk')$data+=['participant_id'=>$member->id,'occupant_version'=>$member->occupant_version];
        if($previous)$data+=['resend_of_id'=>$previous->id,'resend_reason'=>$reason];
        $this->record($data);
        DB::table('audit_logs')->insert(['public_id'=>(string)Str::uuid(),'congress_edition_id'=>$edition->id,'actor_user_id'=>$actor,'actor_type'=>'personnel','actor_role'=>'registration_committee','module'=>'registration','action'=>'participant.ticket_email_requested','subject_type'=>'participant','subject_id'=>(string)$member->id,'result'=>'success','reason'=>$reason,'metadata'=>json_encode(['qr_credential_id'=>$ticket->id,'previous_email_id'=>$previous?->id],JSON_THROW_ON_ERROR),'occurred_at'=>now()]);
    }
    public function certificate(int $id,?int $actor): void
    {
        $c=DB::table('certificates')->where('id',$id)->sole();$p=DB::table('participants')->where('id',$c->participant_id)->sole();
        // Never send a member's certificate to a representative without a verified individual destination.
        $email=CertificateDeliveryAddress::destination($p,CertificateDeliveryAddress::submission($p));
        if(!$email)return;
        $this->record(['idempotency_key'=>hash('sha256','certificate|'.$id),'kind'=>'certificate_issued','congress_edition_id'=>$c->congress_edition_id,'registration_id'=>$c->registration_id,
            'participant_id'=>$p->id,'occupant_version'=>$c->occupant_version,'certificate_id'=>$id,'recipient_type'=>'member','recipient_email'=>$email,'recipient_name'=>$c->recipient_name,'requested_by'=>$actor]);
    }
    /** Explicit staff retry, never an automatic repeat of an accepted or ambiguous send. */
    public function resendCertificate(object $edition, object $cert, int $actor, string $reason): void
    {
        abort_unless($this->ready(),409,'Certificate email delivery is not ready.');
        abort_unless(DB::table('edition_settings')->where('congress_edition_id',$edition->id)->where('status','published')->where('certificate_generation_enabled',true)->where('certificate_delivery_enabled',true)->exists(),409,'Certificate email delivery is disabled.');
        abort_unless((int)$cert->congress_edition_id===(int)$edition->id && app(CertificateIssuance::class)->valid($cert) && !$cert->revoked_at,409,'Certificate is no longer valid.');
        $p=DB::table('participants')->where('id',$cert->participant_id)->where('occupant_version',$cert->occupant_version)->where('status','active')->first();
        $email=$p?CertificateDeliveryAddress::destination($p,CertificateDeliveryAddress::submission($p)):null;
        abort_unless($email && QaMailPolicy::permitsMessage((object)['kind'=>'certificate_issued','congress_edition_id'=>$edition->id,'recipient_email'=>$email,'created_at'=>now()],$edition),409,'No eligible email destination is available.');
        $history=DB::table('email_messages')->where('certificate_id',$cert->id)->where('kind','certificate_issued');
        $previous=(clone $history)->orderByDesc('id')->lockForUpdate()->first();
        if(!$previous){$this->certificate($cert->id,$actor);return;}
        abort_unless(in_array($previous->status,['failed','bounced','cancelled'],true),409,'Only a failed, bounced or cancelled certificate email can be retried. Accepted or uncertain messages are not retried.');
        abort_if((clone $history)->where('created_at','>',now()->subMinute())->exists() || (clone $history)->whereNotNull('resend_of_id')->where('created_at','>',now()->subDay())->count()>=3,429,'Wait before requesting another retry.');
        $this->record(['idempotency_key'=>hash('sha256','certificate-resend|'.$cert->id.'|'.$previous->id),'kind'=>'certificate_issued','congress_edition_id'=>$edition->id,'registration_id'=>$cert->registration_id,'participant_id'=>$p->id,'occupant_version'=>$cert->occupant_version,'certificate_id'=>$cert->id,'recipient_type'=>'member','recipient_email'=>$email,'recipient_name'=>$cert->recipient_name,'requested_by'=>$actor,'resend_of_id'=>$previous->id,'resend_reason'=>$reason]);
    }
    /** Must be called inside the current-edition transaction, with a live evaluation submission. */
    public function verification(object $edition, object $participant, object $submission): bool
    {
        $email=$submission->certificate_delivery_email;
        if (!$email || $submission->certificate_delivery_verified_at || !$this->ready() || !CertificateDeliveryAddress::allowed($edition,$email,$participant)) return false;
        $history=DB::table('email_messages')->where('congress_edition_id',$edition->id)->where('participant_id',$participant->id)->where('occupant_version',$participant->occupant_version)->where('kind','email_verification')->where('recipient_type','member');
        if ((clone $history)->where('created_at','>',now()->subMinute())->exists() || (clone $history)->where('created_at','>',now()->subDay())->count()>=3) return false;
        $code=bin2hex(random_bytes(16));$hash=hash('sha256',$code);$expires=now()->addMinutes(30);
        DB::table('evaluation_submissions')->where('id',$submission->id)->update(['certificate_delivery_token_hash'=>$hash,'certificate_delivery_expires_at'=>$expires]);
        $this->record(['idempotency_key'=>hash('sha256','certificate-verification|'.$submission->id.'|'.$hash),'kind'=>'email_verification','congress_edition_id'=>$edition->id,'registration_id'=>$participant->registration_id,'participant_id'=>$participant->id,'occupant_version'=>$participant->occupant_version,'recipient_type'=>'member','recipient_email'=>$email,'recipient_name'=>'Congress attendee','expires_at'=>$expires],['code'=>$code]);
        return true;
    }
    public function passwordReset(\App\Models\User $user, string $token, int $edition): void
    {
        $this->record(['idempotency_key'=>hash('sha256','reset|'.$user->id.'|'.$token),'kind'=>'password_reset','congress_edition_id'=>$edition,
            'recipient_user_id'=>$user->id,'recipient_type'=>'personnel','recipient_email'=>$user->email,'recipient_name'=>$user->name,
            'expires_at'=>now()->addMinutes((int)config('auth.passwords.users.expire',60))],['token'=>$token,'generation'=>(int)$user->session_generation]);
    }
    public function registrationRejected(object $r,int $actor): void
    {
        $this->record(['idempotency_key'=>hash('sha256','registration_rejected|'.$r->id),'kind'=>'registration_rejected','congress_edition_id'=>$r->congress_edition_id,'registration_id'=>$r->id,
            'recipient_type'=>$r->kind==='bulk'?'representative':'individual','recipient_email'=>$r->contact_email,'recipient_name'=>$r->contact_name,'requested_by'=>$actor]);
    }
    public function competitionDecision(object $entry,string $decision,int $actor,?string $recipientReason=null): void
    {
        abort_unless(in_array($decision,['approved','rejected'],true),422);
        $kind='competition_'.$decision;
        $this->record(['idempotency_key'=>hash('sha256',$kind.'|'.$entry->id),'kind'=>$kind,'congress_edition_id'=>$entry->congress_edition_id,'competition_registration_id'=>$entry->id,
            'recipient_type'=>'competition_contact','recipient_email'=>$entry->contact_email,'recipient_name'=>$entry->contact_name,'requested_by'=>$actor],$decision==='rejected' && filled($recipientReason)?['recipient_reason'=>$recipientReason]:[]);
    }
    public function competitionAmendmentDecision(object $entry,int $amendment,string $decision,int $actor): void
    {
        abort_unless(in_array($decision,['approved','rejected'],true),422);
        $kind='competition_'.$decision;
        $this->record(['idempotency_key'=>hash('sha256','competition_amendment|'.$amendment.'|'.$decision),'kind'=>$kind,
            'congress_edition_id'=>$entry->congress_edition_id,'competition_registration_id'=>$entry->id,
            'recipient_type'=>'competition_contact','recipient_email'=>$entry->contact_email,'recipient_name'=>$entry->contact_name,'requested_by'=>$actor],
            ['amendment_id'=>$amendment]);
    }

    private function amendmentContent(object $m,array $payload,object $e,object $s): ?array
    {
        $decision=$m->kind==='competition_approved'?'approved':'rejected';
        $a=DB::table('competition_amendments')->where('id',$payload['amendment_id'])->where('competition_registration_id',$m->competition_registration_id)->where('congress_edition_id',$e->id)->where('status',$decision)->first();
        $entry=$a?DB::table('competition_registrations')->where('id',$a->competition_registration_id)->where('status','approved')->first():null;
        if(!$s->approval_email_enabled||!$entry||$m->recipient_type!=='competition_contact'||$m->recipient_email!==$entry->contact_email||
            !DB::table('registration_email_verifications')->where('ticket_key',$entry->public_id)->where('congress_edition_id',$e->id)->where('kind','competition')->where('email',strtolower(trim($entry->contact_email)))->whereNotNull('verified_at')->exists())return null;
        // An older approval must not be presented as the current effective roster.
        if($decision==='approved' && DB::table('competition_amendments')->where('competition_registration_id',$entry->id)->where('status','approved')->where('id','>',$a->id)->exists())return null;
        $title=DB::table('competition_versions')->where('id',$entry->competition_version_id)->value('title');
        $body="Your approved competition entry for {$title} at {$e->title} has an amendment decision.\nReference: {$entry->reference_code}\nAmendment: {$a->public_id}\n";
        $body.=$decision==='approved'?'The requested roster change was approved. Contact the Competition Committee for the current roster and payment summary.':'The requested roster change was not approved. Your previous approved roster remains effective. Contact the Competition Committee for details.';
        if($a->settlement_status==='required')$body.="\nAny supplemental payment evidence remains under authorized reconciliation. No automatic refund or transfer was made.";
        $subject='MRITCONG competition amendment '.$decision;
        return ['subject'=>$subject,'body'=>$body,'html'=>EmailPresentation::plain($subject,$body)];
    }

    private function passwordResetContent(object $m,array $payload,object $edition): ?array
    {
        $token=$payload['token']??null;
        $user=\App\Models\User::query()->where('id',$m->recipient_user_id)->where('is_active',true)->whereNotNull('email_verified_at')->first();
        if(!$user || $m->recipient_type!=='personnel' || $user->email!==$m->recipient_email || !is_string($token) || !preg_match('/\A[a-f0-9]{64}\z/D',$token) || (int)$user->session_generation!==($payload['generation']??null)
            || !\Illuminate\Support\Facades\Password::broker('users')->tokenExists($user,$token)) return null;
        // Keep the secret out of the HTTP request path, server logs and referrer URLs.
        $link=PersonnelPortal::baseUrl().'/reset-password/continue#token='.rawurlencode($token).'&email='.rawurlencode($user->email);
        $intro='A password reset was requested for your MRITCONG account. Open the private link below to set a new password.';
        $minutes=(int)config('auth.passwords.users.expire',60);
        $end='This link is valid for up to '.$minutes.' minutes and can only be used once. If you did not request a reset, ignore this email.';
        $content=['subject'=>'Reset your MRITCONG password','body'=>"{$intro}\n\n{$link}\n\n{$end}"];
        $rendered=app(SystemCustomization::class)->renderMail($m,$content,SystemCustomization::mailValues($edition,$user->name));
        if (!$rendered) return null;
        $rendered['html']=EmailPresentation::withResetAction(
            $rendered['html']??EmailPresentation::plain($rendered['subject'],$rendered['body']),
            $link,$rendered['color']??'#032902'
        );
        return $rendered;
    }
    /** Re-resolve recipient, live credential and evidence before claiming/sending. No arbitrary addresses or paths. */
    public function content(object $m): ?array
    {
        $e=DB::table('congress_editions')->where('id',$m->congress_edition_id)->where('status','published')->where('is_current',true)->first();
        $s=$e?DB::table('edition_settings')->where('congress_edition_id',$e->id)->where('status','published')->first():null;
        if(!$e||$m->sender_email!==config('mail.from.address')||$m->sender_name!==app(SystemCustomization::class)->senderName($m->kind,(int)$m->congress_edition_id,$m->email_template_version_id)||!filter_var($m->recipient_email,FILTER_VALIDATE_EMAIL)||\Carbon\CarbonImmutable::parse($m->expires_at)->lte(now()))return null;
        $payload=json_decode(Crypt::decryptString($m->payload_ciphertext),true,512,JSON_THROW_ON_ERROR);
        if(($payload['reference']??null)!==$m->idempotency_key)return null;
        if($m->kind==='password_reset')return $this->passwordResetContent($m,$payload,$e);
        if(!$s)return null;
        if($m->kind==='bulk_member_verification'){
            $p=DB::table('participants as p')->join('registrations as r','r.id','=','p.registration_id')
                ->where('r.congress_edition_id',$e->id)->where('r.kind','bulk')->whereIn('r.status',['pending','on_hold','approved'])
                ->where('p.id',$m->participant_id)->where('p.registration_id',$m->registration_id)->where('p.occupant_version',$m->occupant_version)
                ->where('p.status','active')->where('p.bulk_verification_required',true)->whereNull('p.bulk_email_verified_at')->select('p.*','r.reference_code')->first();
            $token=$payload['token']??null;
            if(!$p||$m->recipient_type!=='member'||$p->email!==$m->recipient_email||!is_string($token)||!preg_match('/\A[a-f0-9]{64}\z/D',$token)||!$p->bulk_email_token_hash||!hash_equals($p->bulk_email_token_hash,hash('sha256',$token)))return null;
            $url=rtrim(config('app.url'),'/').'/register/bulk/member-verification#token='.$token;
            $subject='Verify your MRITCONG attendee email';
            $body="You were included in a bulk registration for {$e->title}.\nBulk reference: {$p->reference_code}\n\nConfirm your own email using this private, single-use link. Your attendee ID and personal QR are issued only after the roster is approved and your email is verified. The link remains valid while your current roster membership is eligible; do not share it.\n\n{$url}\n\nIf you were not expecting this registration, ignore this email or contact the organizer.";
            return ['subject'=>$subject,'body'=>$body,'html'=>EmailPresentation::withAction(EmailPresentation::plain($subject,$body),$url,'Verify my email')];
        }
        if($m->kind==='email_verification'){
            if(!$s->certificate_delivery_enabled || $m->recipient_type!=='member')return null;
            $participant=DB::table('participants as p')->join('registrations as r','r.id','=','p.registration_id')->where('p.id',$m->participant_id)->where('p.registration_id',$m->registration_id)->where('p.occupant_version',$m->occupant_version)->where('p.status','active')->where('r.status','approved')->whereRaw('(NOT p.bulk_verification_required OR p.bulk_email_verified_at IS NOT NULL)')->where('r.congress_edition_id',$e->id)->select('p.*')->first();
            $submission=$participant?CertificateDeliveryAddress::submission($participant):null;$code=$payload['code']??null;
            if(!$submission || $submission->certificate_delivery_verified_at || $submission->certificate_delivery_email!==$m->recipient_email || !is_string($code) || !preg_match('/\A[a-f0-9]{32}\z/D',$code) || !$submission->certificate_delivery_token_hash || !hash_equals($submission->certificate_delivery_token_hash,hash('sha256',$code)) || !$submission->certificate_delivery_expires_at || \Carbon\CarbonImmutable::parse($submission->certificate_delivery_expires_at)->lte(now()))return null;
            return ['subject'=>'Verify your MRITCONG certificate email','body'=>"A certificate delivery address was requested for {$e->title}.\n\nYour verification code: {$code}\n\nReturn to your private evaluation page and enter this code within 30 minutes. If you did not request it, ignore this email. No certificate is attached."];
        }
        if(in_array($m->kind,['competition_approved','competition_rejected'],true)) {
            if(isset($payload['amendment_id'])&&is_int($payload['amendment_id']))return $this->amendmentContent($m,$payload,$e,$s);
            $decision=$m->kind==='competition_approved'?'approved':'rejected';
            $entry=DB::table('competition_registrations')->where('id',$m->competition_registration_id)->where('congress_edition_id',$e->id)->where('status',$decision)->first();
            if(!$s->approval_email_enabled||!$entry||$m->recipient_type!=='competition_contact'||$m->recipient_email!==$entry->contact_email)return null;
            if($decision==='approved'&&DB::table('competition_amendments')->where('competition_registration_id',$entry->id)->where('status','approved')->exists())return null;
            $title=DB::table('competition_versions')->where('id',$entry->competition_version_id)->value('title');
            // Only new, explicitly recipient-facing reasons captured in the encrypted
            // outbox are sent. Never expose historical internal review notes.
            $reason=$decision==='rejected' && is_string($payload['recipient_reason']??null) ? $payload['recipient_reason'] : null;
            $explanation=$reason!==null?"\n\nReason: ".$reason:"";
            return app(SystemCustomization::class)->renderMail($m,['subject'=>'MRITCONG competition registration '.$decision,'body'=>"Your competition registration for {$title} at {$e->title} has been {$decision}.\nReference: {$entry->reference_code}{$explanation}\nContact the competition committee for details or assistance."],SystemCustomization::mailValues($e,$entry->contact_name)+['competition_title'=>(string)$title,'competition_reference'=>$entry->reference_code]);
        }
        $status=$m->kind==='registration_rejected'?'rejected':'approved';
        $r=DB::table('registrations')->where('id',$m->registration_id)->where('congress_edition_id',$m->congress_edition_id)->where('status',$status)->first();
        if(!$r)return null;
        if($m->kind==='registration_rejected') {
            if(!$s->approval_email_enabled||$m->recipient_email!==$r->contact_email||$m->recipient_type!==($r->kind==='bulk'?'representative':'individual'))return null;
            return app(SystemCustomization::class)->renderMail($m,['subject'=>'MRITCONG registration not approved','body'=>"Your registration for {$e->title} was not approved.\nReference: {$r->reference_code}\nContact the registration committee for details or assistance."],SystemCustomization::mailValues($e,$r->contact_name)+['registration_reference'=>$r->reference_code]);
        }
        if($m->kind==='registration_approved' && $m->recipient_type==='member'){
            if($r->kind!=='bulk')return null;
            $member=DB::table('participants')->where('id',$m->participant_id)->where('registration_id',$r->id)->where('occupant_version',$m->occupant_version)->first();
            if(!$member||!BulkMemberVerification::eligible($r,$member)||(!$s->approval_email_enabled&&!$member->bulk_verification_required))return null;
            $ticket=app(IndividualAttendance::class)->personalTicket($e,(int)$m->participant_id);
            if(!$ticket || (int)$ticket->id!==(int)$m->qr_credential_id || (int)$ticket->occupant_version!==(int)$m->occupant_version
                || $ticket->email!==$m->recipient_email || $ticket->full_name!==$m->recipient_name)return null;
            $token=Crypt::decryptString($ticket->token_ciphertext);
            if(!hash_equals($ticket->token_hash,hash('sha256',$token)))return null;
            $link=rtrim(config('app.url'),'/').'/evaluation';
            return app(SystemCustomization::class)->renderMail($m,['subject'=>'Your MRITCONG attendee confirmation',
                'body'=>"Your registration for {$e->title} has been approved.\nAttendee ID: {$ticket->attendee_code}\nOriginal reference: {$ticket->reference_code}\nPresent your own attached QR at entry. Do not share it.\nEvaluation: {$link}",
                'bytes'=>TicketQr::png($token),'name'=>($ticket->attendee_code??$ticket->reference_code).'.png','mime'=>'image/png'],
                SystemCustomization::mailValues($e,$ticket->full_name)+['registration_reference'=>$ticket->reference_code]);
        }
        if($m->kind==='registration_approved'){
            if(!$s->approval_email_enabled||$m->recipient_email!==$r->contact_email||$m->recipient_type!==($r->kind==='bulk'?'representative':'individual'))return null;
            $q=DB::table('qr_credentials')->where('id',$m->qr_credential_id)->where('registration_id',$r->id)->whereNull('revoked_at')->first();
            $ticket=app(IndividualAttendance::class)->ticket($e,$r->id);
            if(!$q||!$ticket||!hash_equals($q->token_hash,$ticket->token_hash))return null;
            $token=Crypt::decryptString($ticket->token_ciphertext);if(!hash_equals($q->token_hash,hash('sha256',$token)))return null;
            $link=rtrim(config('app.url'),'/').'/evaluation';
            $instructions=($ticket->attendee_code?"\nAttendee ID: {$ticket->attendee_code}":'')."\n\nCongress evaluation: {$link}\nUse your own registered email address and the code sent to your inbox. Evaluation requires recorded attendance and an open questionnaire.";
            if($r->kind==='bulk')$instructions.="\nRoster payment approval does not confirm an unverified member. Only members who have verified their personal email are eligible for individual tickets and group attendance. Share the common evaluation link with each confirmed attendee.";
            $rendered=app(SystemCustomization::class)->renderMail($m,['subject'=>'MRITCONG registration approved','body'=>"Your registration for {$e->title} has been approved.\nReference: {$r->reference_code}\nPresent the attached private QR code to the registration committee. Do not post it publicly.".$instructions,
                'bytes'=>TicketQr::png($token),'name'=>$r->reference_code.'.png','mime'=>'image/png'],SystemCustomization::mailValues($e,$ticket->full_name)+['registration_reference'=>$r->reference_code]);
            if($rendered && isset($link)){if(!isset($rendered['html']))$rendered['html']='<!doctype html><html><body><p>'.nl2br(htmlspecialchars($rendered['body'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')).'</p></body></html>';$safe=htmlspecialchars($link,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');$rendered['html']=str_replace('</body>','<p><a href="'.$safe.'">Open congress evaluation</a></p></body>',$rendered['html']);}
            return $rendered;
        }
        if($m->kind!=='certificate_issued'||!$s->certificate_delivery_enabled||!$s->certificate_generation_enabled)return null;
        $c=DB::table('certificates')->where('id',$m->certificate_id)->where('registration_id',$r->id)->where('participant_id',$m->participant_id)->where('occupant_version',$m->occupant_version)->where('status','issued')->whereNull('revoked_at')->first();
        $p=$c?DB::table('participants')->where('id',$c->participant_id)->where('registration_id',$r->id)->where('occupant_version',$c->occupant_version)->where('status','active')->first():null;
        if(!$p||CertificateDeliveryAddress::destination($p,CertificateDeliveryAddress::submission($p))!==$m->recipient_email||$c->recipient_name!==$m->recipient_name||$c->disk!=='local'||!preg_match('/\Acertificates\/[a-f0-9-]{36}\.pdf\z/D',$c->storage_path))return null;
        $valid=DB::table('evaluation_submissions as s')->join('attendance_records as a','a.id','=','s.attendance_record_id')->where('s.id',$c->evaluation_submission_id)->where('s.participant_id',$p->id)->where('s.registration_id',$r->id)->where('s.occupant_version',$p->occupant_version)->whereColumn('a.occupant_version','s.occupant_version')->whereNull('s.voided_at')->whereNull('a.voided_at')->whereRaw('COALESCE(s.preferred_certificate_name, ?) = ?',[$p->full_name,$c->recipient_name])->exists();
        if(!$valid||!Storage::disk('local')->exists($c->storage_path))return null;
        $bytes=Storage::disk('local')->get($c->storage_path);if(!is_string($bytes)||!hash_equals($c->file_sha256,hash('sha256',$bytes)))return null;
        return app(SystemCustomization::class)->renderMail($m,['subject'=>'MRITCONG certificate of participation','body'=>"Attached to this email is your Certificate of Participation for {$e->title} in recognition of your active participation.\nReference: {$c->reference_code}\nYou may verify its authenticity using the certificate verification page on the official system.",
            'bytes'=>$bytes,'name'=>$c->reference_code.'.pdf','mime'=>'application/pdf'],SystemCustomization::mailValues($e,$c->recipient_name)+['registration_reference'=>$r->reference_code,'certificate_reference'=>$c->reference_code]);
    }
}
