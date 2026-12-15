<?php

namespace Tests\Integration;

use App\Jobs\SendCommitteeInvitation;
use App\Models\EmailMessage;
use App\Services\CommitteeInvitations;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

final class EmailOutboxTest extends IntegrationTestCase
{
    use DatabaseTransactions;

    private int $admin;
    private int $edition;
    private ArrayTransport $transport;
    private const SENDER = 'sender@example.invalid';
    private const RECIPIENT = 'invitee@example.invalid';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2035-01-10 10:00:00', 'Asia/Manila'));
        self::assertSame('array', config('mail.default'));
        self::assertSame(['array'], array_keys(config('mail.mailers')));
        self::assertSame('database', config('queue.default'));
        self::assertSame('pgsql', config('queue.connections.database.connection'));
        self::assertFalse(config('mritcong-invitations.enabled'));
        $this->admin = DB::table('users')->insertGetId([
            'name' => 'TEST ONLY admin', 'email' => 'admin@example.invalid',
            'password' => Hash::make('Integration-only!42'), 'email_verified_at' => now(),
            'account_type' => 'super_admin', 'is_active' => true, 'session_generation' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $content = 'TEST ONLY privacy notice';
        DB::table('privacy_policies')->insert([
            'audience' => 'personnel', 'version' => 1, 'title' => 'TEST ONLY notice',
            'content' => $content, 'content_hash' => hash('sha256', $content), 'status' => 'published',
            'created_by' => $this->admin, 'published_by' => $this->admin,
            'published_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->edition = DB::table('congress_editions')->insertGetId([
            'edition_number' => 101, 'year' => 2035, 'title' => 'TEST ONLY congress',
            'slug' => 'integration-email-test', 'theme' => 'TEST ONLY',
            'host_institution' => 'TEST ONLY', 'venue' => 'TEST ONLY',
            'congress_date'=>'2035-01-20', 'capacity' => 100,
            'status' => 'published', 'is_current' => true, 'published_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        // The job explicitly selects mailer smtp. Its name is simulated; its actual
        // transport remains array. Replace the whole mailer list, never add a network transport.
        config([
            'app.url' => 'https://mritcong.example.com',
            'mritcong-invitations.enabled' => true,
            'mail.default' => 'smtp',
            'mail.mailers' => ['smtp' => ['transport' => 'array', 'host' => 'smtp.example.invalid',
                'username' => self::SENDER, 'password' => 'TEST ONLY not a credential']],
            'mail.from.address' => self::SENDER, 'mail.from.name' => 'TEST ONLY',
        ]);
        Mail::purge('smtp');
        $transport = Mail::mailer('smtp')->getSymfonyTransport();
        self::assertInstanceOf(ArrayTransport::class, $transport);
        $this->transport = $transport;
        self::assertTrue(app(CommitteeInvitations::class)->readiness()['ready']);
    }

    private function issue(string $email = self::RECIPIENT): EmailMessage
    {
        app(CommitteeInvitations::class)->issue($this->admin, [
            'full_name' => 'TEST ONLY invitee', 'email' => $email,
            'congress_edition_id' => $this->edition, 'committee_role' => 'registration_committee',
            'reason' => 'TEST ONLY email integration',
        ]);
        return EmailMessage::query()->where('recipient_email', $email)->sole();
    }

    private function runJob(EmailMessage $message): void
    {
        (new SendCommitteeInvitation((int) $message->id))->handle(app(CommitteeInvitations::class));
    }

    private function assertTerminal(EmailMessage $message, string $status, ?string $code = null): void
    {
        $message->refresh();
        self::assertSame($status, $message->status->value);
        self::assertNull($message->getRawOriginal('payload_ciphertext'));
        self::assertNotNull($message->payload_purged_at);
        self::assertNull($message->lease_token);
        self::assertNull($message->lease_expires_at);
        self::assertSame($code, $message->last_error_code);
    }

    private function assertAttempt(EmailMessage $message, string $status, ?string $code = null): void
    {
        $attempt = DB::table('email_delivery_attempts')->where('email_message_id', $message->id)->sole();
        self::assertSame(1, (int) $attempt->attempt_number);
        self::assertSame('smtp', $attempt->provider);
        self::assertSame($status, $attempt->status);
        self::assertSame($code, $attempt->error_code);
        self::assertFalse((bool) $attempt->retryable);
        self::assertNotNull($attempt->finished_at);
        self::assertTrue(Carbon::parse($attempt->finished_at)->gte(Carbon::parse($attempt->started_at)));
    }

    public function test_real_database_queue_executes_renders_and_suppresses_duplicate_delivery(): void
    {
        $message = $this->issue();
        $token = $message->payload_ciphertext['token'];
        $invitation = DB::table('committee_invitations')->where('id', $message->committee_invitation_id)->sole();
        $queued = DB::table('jobs')->sole();
        self::assertTrue(str_contains($queued->payload, 'SendCommitteeInvitation'));
        self::assertFalse(str_contains($queued->payload, $token));
        self::assertFalse(str_contains($queued->payload, self::RECIPIENT));
        $job = Queue::connection('database')->pop('default');
        self::assertNotNull($job);
        $job->fire(); // Actual serialized job execution, in this guarded process and transaction.
        self::assertTrue($job->isDeleted());
        $this->assertDatabaseCount('jobs', 0);
        $this->assertTerminal($message, 'accepted');
        $this->assertAttempt($message, 'accepted');
        self::assertSame(1, $message->attempt_count);
        self::assertNotNull($message->accepted_at);
        self::assertNull($message->delivered_at);
        self::assertCount(1, $this->transport->messages());
        $sent = $this->transport->messages()->sole();
        $email = $sent->getOriginalMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertSame(self::RECIPIENT, $sent->getEnvelope()->getRecipients()[0]->getAddress());
        self::assertCount(1, $sent->getEnvelope()->getRecipients());
        self::assertSame(self::SENDER, $sent->getEnvelope()->getSender()->getAddress());
        self::assertSame('MRITCONG personnel invitation', $email->getSubject());
        $html = (string) $email->getHtmlBody();
        self::assertTrue(str_contains($html, 'Registration Committee'));
        self::assertTrue(str_contains($html, 'TEST ONLY congress'));
        self::assertTrue(str_contains($html, 'Activate personnel account'));
        self::assertStringContainsString('max-width:600px',$html);
        self::assertTrue(str_contains($html, 'https://mritcong.example.com/personnel/invitations/'.$invitation->public_id.'#'.$token));
        self::assertTrue(str_contains($html, 'January 12, 2035, 10:00 AM PHT'));
        $this->runJob($message);
        self::assertCount(1, $this->transport->messages());
        $this->assertDatabaseCount('email_delivery_attempts', 1);
        self::assertFalse(str_contains(json_encode(DB::table('email_delivery_attempts')->get()), $token));
        self::assertFalse(str_contains(json_encode(DB::table('audit_logs')->get()), $token));
    }

    public function test_not_ready_and_not_yet_available_leave_pending_message_untouched(): void
    {
        $message = $this->issue();
        $ciphertext = $message->getRawOriginal('payload_ciphertext');
        config(['mritcong-invitations.enabled' => false]);
        $this->runJob($message);
        self::assertSame('pending', $message->fresh()->status->value);
        config(['mritcong-invitations.enabled' => true]);
        $message->forceFill(['available_at' => now()->addHour()])->save();
        $this->runJob($message);
        $message->refresh();
        self::assertSame('pending', $message->status->value);
        self::assertTrue($ciphertext === $message->getRawOriginal('payload_ciphertext'));
        self::assertSame(0, $message->attempt_count);
        self::assertCount(0, $this->transport->messages());
        $this->assertDatabaseCount('email_delivery_attempts', 0);
    }

    public function test_sender_and_recipient_mismatch_cancel_without_delivery(): void
    {
        $recipient = $this->issue();
        $recipient->forceFill(['recipient_email' => 'wrong@example.invalid'])->save();
        $this->runJob($recipient);
        $this->assertTerminal($recipient, 'cancelled');
        $sender = $this->issue('second@example.invalid');
        $sender->forceFill(['sender_email' => 'wrong@example.invalid'])->save();
        $this->runJob($sender);
        $this->assertTerminal($sender, 'cancelled');
        self::assertCount(0, $this->transport->messages());
        $this->assertDatabaseCount('email_delivery_attempts', 0);
    }

    public function test_revoked_and_expired_invitations_cannot_send(): void
    {
        $revoked = $this->issue();
        app(CommitteeInvitations::class)->revoke($this->admin, $revoked->committee_invitation_id, 'TEST ONLY revoke');
        $this->runJob($revoked);
        $this->assertTerminal($revoked, 'cancelled');
        $expired = $this->issue('expired@example.invalid');
        $this->travel(49)->hours();
        $this->runJob($expired);
        $this->assertTerminal($expired, 'cancelled');
        self::assertCount(0, $this->transport->messages());
        $this->assertDatabaseCount('email_delivery_attempts', 0);
    }

    public function test_wrong_token_is_failed_and_secret_is_purged(): void
    {
        $message = $this->issue();
        $message->forceFill(['payload_ciphertext' => ['token' => str_repeat('0', 64)]])->save();
        $this->runJob($message);
        $this->assertTerminal($message, 'failed', 'invalid_payload');
        $this->assertAttempt($message, 'failed', 'invalid_payload');
        self::assertNotNull($message->failed_at);
        $this->runJob($message);
        self::assertCount(0, $this->transport->messages());
        $this->assertDatabaseCount('email_delivery_attempts', 1);
    }

    public function test_brevo_budget_blocks_before_provider_http_request(): void
    {
        $http = new \Illuminate\Http\Client\Factory;
        $http->preventStrayRequests();
        $http->fake(['https://api.brevo.com/v3/smtp/email'=>\Illuminate\Http\Client\Factory::response(['messageId'=>'test-id'],201)]);
        $transport=new \App\Mail\BrevoTransport($http,'TEST ONLY','sender@example.invalid',null,static fn()=>false);
        $message=(new Email)->from('sender@example.invalid')->to('recipient@example.invalid')->subject('TEST ONLY')->text('TEST ONLY');
        try{$transport->send($message);self::fail('Expected budget block.');}
        catch(\App\Mail\BrevoBudgetBlocked){self::assertCount(0,$http->recorded());}
    }

    public function test_brevo_invitation_uses_fake_http_and_records_provider_id_once(): void
    {
        $http = new \Illuminate\Http\Client\Factory;
        $http->preventStrayRequests();
        $endpoint = 'https://api.brevo.com/v3/smtp/email';
        $id = '<test-provider@example.invalid>';
        $http->fake([$endpoint => \Illuminate\Http\Client\Factory::response(['messageId' => $id], 201)]);
        app()->instance(\Illuminate\Http\Client\Factory::class, $http);
        config(['mail.default' => 'brevo', 'mail.mailers' => ['brevo' => [
            'transport' => 'brevo', 'key' => 'TEST ONLY not a credential',
        ]]]);
        Mail::purge('brevo');
        self::assertInstanceOf(\App\Mail\BrevoTransport::class, Mail::mailer('brevo')->getSymfonyTransport());
        self::assertTrue(app(CommitteeInvitations::class)->readiness()['ready']);
        $subject='TEST ONLY invitation for {{recipient_name}}';
        $body=\App\Services\EmailTemplateContent::encode('committee_invitation',$subject,\App\Services\PolicyContent::PREFIX.json_encode([['tag'=>'strong','children'=>['Welcome {{committee_role}}']]]),'TEST ONLY custom sender','#032902','TEST ONLY heading','TEST ONLY footer');
        $templateId=DB::table('email_template_versions')->insertGetId(['template_key'=>'committee_invitation','version'=>1,'subject_template'=>$subject,'body_template'=>$body,'status'=>'published','created_by'=>$this->admin,'published_by'=>$this->admin,'published_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
        $message = $this->issue();
        self::assertSame($templateId,$message->email_template_version_id);
        self::assertSame('TEST ONLY custom sender',$message->sender_name);
        DB::table('email_template_versions')->where('id',$templateId)->update(['status'=>'retired','retired_at'=>now()]);
        $token = $message->payload_ciphertext['token'];
        $this->runJob($message);
        $this->runJob($message);
        $this->assertTerminal($message, 'accepted');
        $this->assertDatabaseHas('email_delivery_attempts', [
            'email_message_id' => $message->id, 'provider' => 'brevo',
            'provider_message_id' => $id, 'status' => 'accepted', 'retryable' => false,
        ]);
        self::assertCount(1, $http->recorded());
        $payload = $http->recorded()[0][0]->data();
        self::assertSame(self::RECIPIENT, $payload['to'][0]['email']);
        self::assertSame('TEST ONLY invitation for TEST ONLY invitee',$payload['subject']);
        self::assertSame('TEST ONLY custom sender',$payload['sender']['name']);
        self::assertStringContainsString('<strong>Welcome Registration Committee</strong>',$payload['htmlContent']);
        self::assertStringContainsString('TEST ONLY footer',$payload['htmlContent']);
        self::assertStringContainsString('#'.$token, $payload['htmlContent']);
        self::assertNull($message->delivered_at);
    }

    public function test_hosted_qa_mail_uses_only_the_dedicated_queue_and_approved_new_messages(): void
    {
        $old = $this->issue('old@example.invalid');
        self::assertSame('default', DB::table('jobs')->sole()->queue);
        $this->travelTo(now()->addMinute());
        DB::table('congress_editions')->where('id', $this->edition)->update(['slug' => 'qa-integration-email-test']);
        $http = new \Illuminate\Http\Client\Factory;
        $http->preventStrayRequests();
        $http->fake(['https://api.brevo.com/v3/smtp/email' => \Illuminate\Http\Client\Factory::response(['messageId' => '<qa-provider@example.invalid>'], 201)]);
        app()->instance(\Illuminate\Http\Client\Factory::class, $http);
        config([
            'mail.default' => 'array',
            'mail.mailers' => ['array'=>['transport'=>'array'], 'brevo'=>['transport'=>'brevo','key'=>'TEST ONLY']],
            'mail.qa' => ['enabled'=>true,'edition_slug'=>'qa-integration-email-test','recipients'=>self::RECIPIENT.',old@example.invalid','not_before'=>now()->utc()->format('Y-m-d\\TH:i:s\\Z')],
        ]);
        Mail::purge('brevo');
        self::assertTrue(app(CommitteeInvitations::class)->readiness()['ready']);
        $this->runJob($old);
        self::assertSame('pending', $old->fresh()->status->value);
        self::assertCount(0, $http->recorded());
        try {
            $this->issue('outsider@example.invalid');
            self::fail('Unapproved invitation was accepted.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            self::assertArrayHasKey('invitation', $e->errors());
        }
        $message = $this->issue();
        self::assertSame(1, DB::table('jobs')->where('queue', \App\Services\QaMailPolicy::QUEUE)->count());
        $job = Queue::connection('database')->pop(\App\Services\QaMailPolicy::QUEUE);
        self::assertNotNull($job);
        $job->fire();
        self::assertTrue($job->isDeleted());
        $this->runJob($message);
        $this->assertTerminal($message, 'accepted');
        self::assertCount(1, $http->recorded());
        self::assertSame(self::RECIPIENT, $http->recorded()[0][0]->data()['to'][0]['email']);
        self::assertSame(1, DB::table('jobs')->where('queue', 'default')->count());
        self::assertSame('array', config('mail.default'));
    }

    public function test_live_mail_uses_only_the_official_queue_and_new_scoped_messages(): void
    {
        $old = $this->issue('old@example.invalid');
        self::assertSame('default', DB::table('jobs')->sole()->queue);
        $this->travelTo(now()->addMinute());
        DB::table('congress_editions')->where('id', $this->edition)->update(['slug'=>'9th-mimaropa-regional-it-congress']);
        $http = new \Illuminate\Http\Client\Factory;
        $http->preventStrayRequests();
        $http->fake(['https://api.brevo.com/v3/smtp/email'=>\Illuminate\Http\Client\Factory::response(['messageId'=>'<live-provider@example.invalid>'],201)]);
        app()->instance(\Illuminate\Http\Client\Factory::class,$http);
        config(['mail.default'=>'array','mail.mailers'=>['array'=>['transport'=>'array'],'brevo'=>['transport'=>'brevo','key'=>'TEST ONLY']],
            'mail.qa'=>['enabled'=>false,'live_enabled'=>true,'live_edition_slug'=>'9th-mimaropa-regional-it-congress','live_not_before'=>now()->utc()->format('Y-m-d\\TH:i:s\\Z')]]);
        Mail::purge('brevo');
        self::assertTrue(app(CommitteeInvitations::class)->readiness()['ready']);
        $this->runJob($old);
        self::assertSame('pending',$old->fresh()->status->value);
        self::assertCount(0,$http->recorded());
        $message=$this->issue();
        self::assertSame(1, DB::table('jobs')->where('queue',\App\Services\QaMailPolicy::LIVE_QUEUE)->count());
        self::assertSame(0, DB::table('jobs')->where('queue',\App\Services\QaMailPolicy::QUEUE)->count());
        $job=Queue::connection('database')->pop(\App\Services\QaMailPolicy::LIVE_QUEUE);
        self::assertNotNull($job);
        $job->fire();
        self::assertTrue($job->isDeleted());
        $this->runJob($message);
        $this->assertTerminal($message,'accepted');
        self::assertCount(1,$http->recorded());
        self::assertSame(self::RECIPIENT,$http->recorded()[0][0]->data()['to'][0]['email']);
        self::assertSame(1, DB::table('jobs')->where('queue','default')->count());
        self::assertSame('array',config('mail.default'));
    }

    public function test_operational_brevo_uses_current_edition_without_recipient_allowlist(): void
    {
        $old = $this->issue('old@example.invalid');
        $this->travelTo(now()->addMinute());
        $http = new \Illuminate\Http\Client\Factory;
        $http->preventStrayRequests();
        $http->fake(['https://api.brevo.com/v3/smtp/email' => \Illuminate\Http\Client\Factory::response(['messageId'=>'brevo-test-id'],201)]);
        app()->instance(\Illuminate\Http\Client\Factory::class,$http);
        config(['mail.default'=>'array','mail.mailers'=>['array'=>['transport'=>'array'],'brevo'=>['transport'=>'brevo','key'=>'TEST ONLY']],
            'mail.operational.not_before'=>now()->utc()->format('Y-m-d\TH:i:s\Z'), 'mritcong-access.personnel_host'=>'staff.example.com']);
        // Production-mode policy derives recipients from workflow records, even if stale test configuration exists.
        config(['mail.qa'=>['enabled'=>true,'recipients'=>'unrelated@example.invalid','edition_slug'=>'qa-obsolete']]);
        $policy=\App\Services\QaMailPolicy::current();
        $edition=DB::table('congress_editions')->where('id',$this->edition)->first();
        self::assertTrue($policy->operational());
        self::assertTrue($policy->allowsRegistrationVerification($edition,'newperson@example.invalid',now()));
        self::assertTrue($policy->allowsRegistrationVerification($edition,'another@example.invalid',now()));
        foreach ([null,'','   ',false] as $missingTime) self::assertFalse($policy->allowsRegistrationVerification($edition,'newperson@example.invalid',$missingTime));
        Mail::purge('brevo');
        self::assertTrue(app(CommitteeInvitations::class)->readiness()['ready']);
        $this->runJob($old);
        self::assertSame('pending',$old->fresh()->status->value);
        self::assertCount(0,$http->recorded());
        $message=$this->issue('newperson@example.invalid');
        $job=Queue::connection('database')->pop(\App\Services\QaMailPolicy::OPERATIONAL_QUEUE);
        self::assertNotNull($job);
        $job->fire();
        $this->runJob($message);
        $this->assertTerminal($message,'accepted');
        $candidate=DB::table('email_messages')->where('id',$message->id)->first();
        self::assertTrue($policy->allowsMessage($candidate,$edition));
        foreach ([null,'','   ',false] as $missingTime) { $invalid=clone $candidate; $invalid->created_at=$missingTime; self::assertFalse($policy->allowsMessage($invalid,$edition)); }
        self::assertCount(1,$http->recorded());
        self::assertSame('newperson@example.invalid',$http->recorded()[0][0]->data()['to'][0]['email']);
        self::assertTrue($http->recorded()[0][0]->hasHeader('api-key', 'TEST ONLY'));
        self::assertStringContainsString('https://staff.example.com/personnel/invitations/', $http->recorded()[0][0]->data()['htmlContent']);
        $this->assertDatabaseHas('email_delivery_attempts',['email_message_id'=>$message->id,'provider'=>'brevo','provider_message_id'=>'brevo-test-id','status'=>'accepted']);
        self::assertSame(1,DB::table('jobs')->where('queue','default')->count());
        DB::table('congress_editions')->where('id',$this->edition)->update(['slug'=>'qa-old-setup']);
        self::assertFalse(app(CommitteeInvitations::class)->readiness()['ready']);
    }

    public function test_transport_exception_is_uncertain_and_never_automatically_retried(): void
    {
        $message = $this->issue();
        $transport = new class extends ArrayTransport {
            public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
            {
                parent::send($message, $envelope); // Simulate an acceptance before connection failure.
                throw new \RuntimeException('TEST ONLY simulated ambiguous delivery');
            }
        };
        Mail::mailer('smtp')->setSymfonyTransport($transport);
        $this->runJob($message);
        $this->assertTerminal($message, 'uncertain', 'smtp_outcome_unknown');
        $this->assertAttempt($message, 'uncertain', 'smtp_outcome_unknown');
        self::assertNull($message->accepted_at);
        self::assertNull($message->delivered_at);
        $this->runJob($message);
        self::assertCount(1, $transport->messages());
        $this->assertDatabaseCount('email_delivery_attempts', 1);
    }

    public function test_recovery_preview_and_apply_expired_lease_and_pending_dispatch(): void
    {
        $lease = $this->issue();
        $expired = $this->issue('expired@example.invalid');
        $pending = $this->issue('pending@example.invalid');
        $lease->forceFill(['status' => 'sending', 'lease_token' => (string) Str::uuid(),
            'lease_expires_at' => now()->subMinute(), 'attempt_count' => 1])->save();
        DB::table('email_delivery_attempts')->insert([
            'public_id' => (string) Str::uuid(), 'email_message_id' => $lease->id,
            'attempt_number' => 1, 'provider' => 'smtp', 'status' => 'started',
            'started_at' => now()->subMinutes(3), 'created_at' => now()->subMinutes(3),
        ]);
        $expired->forceFill(['expires_at' => now()->subSecond()])->save();
        Queue::fake(); // Observe only the recovery dispatch; existing queued fixtures roll back.
        $this->artisan('mritcong:invitations:recover')->expectsOutput('Preview only. No changes.')->assertSuccessful();
        self::assertSame('sending', $lease->fresh()->status->value);
        self::assertSame('pending', $expired->fresh()->status->value);
        Queue::assertNothingPushed();
        $this->artisan('mritcong:invitations:recover', ['--apply' => true])
            ->expectsConfirmation('Apply authorized invitation outbox recovery?', 'yes')->assertSuccessful();
        $this->assertTerminal($lease, 'uncertain', 'worker_lease_expired');
        $this->assertAttempt($lease, 'uncertain', 'worker_lease_expired');
        $this->assertTerminal($expired, 'cancelled');
        self::assertSame('pending', $pending->fresh()->status->value);
        Queue::assertPushed(SendCommitteeInvitation::class, fn ($job) => $job->messageId === (int) $pending->id);
        Queue::assertPushed(SendCommitteeInvitation::class, 1);
        $this->runJob($lease);
        $this->runJob($expired);
        self::assertCount(0, $this->transport->messages());
        $this->assertDatabaseCount('email_delivery_attempts', 1);
    }
}
