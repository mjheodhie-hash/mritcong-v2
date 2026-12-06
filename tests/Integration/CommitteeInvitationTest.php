<?php

namespace Tests\Integration;

use App\Jobs\SendCommitteeInvitation;
use App\Models\EmailMessage;
use App\Models\User;
use App\Services\CommitteeInvitations;
use App\Services\PersonnelManagement;
use App\Services\PersonnelPrivacy;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

final class CommitteeInvitationTest extends IntegrationTestCase
{
    use DatabaseTransactions;

    private const ADMIN_URL = '/admin/committee-invitations';
    private const GUEST_URL = '/personnel/invitations/';
    private const PASSWORD = 'Integration-only!42';
    private const EMAIL = 'invitee@example.invalid';
    private User $admin;
    private int $edition;
    private int $policy;
    private string $policyHash;

    protected function setUp(): void
    {
        parent::setUp(); // Safety::boot checks the real database and removes external transports first.
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2035-01-10 10:00:00', 'Asia/Manila'));
        self::assertSame('array', config('mail.default'));
        self::assertSame(['array'], array_keys(config('mail.mailers')));
        self::assertFalse(config('mritcong-invitations.enabled'));
        Queue::fake();
        Mail::fake();
        $this->admin = $this->personnel('super_admin', 'admin@example.invalid');
        $this->publishPrivacy(1);
        $this->acknowledge($this->admin);
        $this->edition = DB::table('congress_editions')->insertGetId([
            'edition_number' => 101, 'year' => 2035, 'title' => 'TEST ONLY congress',
            'slug' => 'integration-invitation-test', 'theme' => 'TEST ONLY',
            'host_institution' => 'TEST ONLY', 'venue' => 'TEST ONLY',
            'congress_date'=>'2035-01-20', 'capacity' => 100,
            'status' => 'published', 'is_current' => true, 'published_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function personnel(string $type, string $email): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'TEST ONLY '.$type, 'email' => $email,
            'password' => Hash::make(self::PASSWORD), 'email_verified_at' => now(),
            'account_type' => $type, 'is_active' => true, 'session_generation' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return User::query()->findOrFail($id);
    }

    private function publishPrivacy(int $version): void
    {
        $content = 'TEST ONLY personnel privacy notice version '.$version;
        $this->policyHash = hash('sha256', $content);
        $this->policy = DB::table('privacy_policies')->insertGetId([
            'audience' => 'personnel', 'version' => $version, 'title' => 'TEST ONLY privacy notice',
            'content' => $content, 'content_hash' => $this->policyHash, 'status' => 'published',
            'created_by' => $this->admin->id, 'published_by' => $this->admin->id,
            'published_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function acknowledge(User $user): void
    {
        $privacy = app(PersonnelPrivacy::class);
        $policy = $privacy->current();
        self::assertNotNull($policy);
        self::assertTrue($privacy->record($user->id, $privacy->ticket($policy)));
    }

    private function simulateReadiness(): void
    {
        // The production service checks the mailer name and credentials. Only fake values
        // are used here; even the smtp-named alias has the non-network array transport.
        // The queue and mail facades are already faked; no delivery job is executed.
        config([
            'app.url' => 'https://mritcong.example.com',
            'mritcong-invitations.enabled' => true,
            'mail.default' => 'smtp',
            'mail.mailers.smtp' => ['transport' => 'array', 'host' => 'smtp.example.invalid',
                'username' => 'sender@example.invalid', 'password' => 'TEST ONLY not a credential'],
            'mail.from.address' => 'sender@example.invalid', 'mail.from.name' => 'TEST ONLY',
        ]);
        self::assertSame('array', config('mail.mailers.smtp.transport'));
        self::assertTrue(app(CommitteeInvitations::class)->readiness()['ready']);
    }

    private function fields(array $changes = []): array
    {
        return array_replace([
            'full_name' => 'TEST ONLY invitee', 'email' => self::EMAIL,
            'congress_edition_id' => $this->edition, 'committee_role' => 'registration_committee',
            ...$this->confirm(),
        ], $changes);
    }

    private function confirm(): array
    {
        return ['reason' => 'TEST ONLY integration', 'confirm' => true, 'current_password' => self::PASSWORD];
    }

    private function issue(array $changes = []): object
    {
        $this->postJson(self::ADMIN_URL, $this->fields($changes))->assertRedirect(self::ADMIN_URL);
        return DB::table('committee_invitations')->latest('id')->first();
    }

    private function message(object $invitation): EmailMessage
    {
        return EmailMessage::query()->where('committee_invitation_id', $invitation->id)->sole();
    }

    private function token(object $invitation): string
    {
        return $this->message($invitation)->payload_ciphertext['token'];
    }

    private function guest(): void
    {
        $this->app['auth']->guard('web')->logout();
        $session = $this->app['session']->driver();
        $session->invalidate();
        $session->regenerateToken();
        $session->save();
        $this->withCookie($session->getName(), $session->getId())->withCredentials();
        $this->assertGuest('web');
    }

    private function activation(string $token, array $changes = []): array
    {
        return array_replace([
            'token' => $token, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ], $changes);
    }

    private function assertNoActivation(): void
    {
        $this->assertDatabaseMissing('users', ['email' => self::EMAIL]);
        $this->assertDatabaseCount('edition_memberships', 0);
        $this->assertDatabaseMissing('privacy_acknowledgments', ['context' => 'personnel_invitation']);
    }

    public function test_readiness_and_admin_confirmation_are_required(): void
    {
        $this->actingAs($this->admin);
        $this->postJson(self::ADMIN_URL, $this->fields())->assertUnprocessable()->assertJsonValidationErrors('invitation');
        $this->simulateReadiness();
        $this->postJson(self::ADMIN_URL, $this->fields(['current_password' => 'wrong']))->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->postJson(self::ADMIN_URL, $this->fields(['confirm' => false]))->assertUnprocessable()->assertJsonValidationErrors('confirm');
        $this->postJson(self::ADMIN_URL, $this->fields(['committee_role' => 'super_admin']))->assertUnprocessable()->assertJsonValidationErrors('committee_role');
        DB::table('congress_editions')->where('id', $this->edition)->update(['is_current' => false]);
        self::assertFalse(app(CommitteeInvitations::class)->readiness()['checks']['current_edition']);
        $this->postJson(self::ADMIN_URL, $this->fields())->assertUnprocessable()->assertJsonValidationErrors('invitation');
        $this->assertDatabaseCount('committee_invitations', 0);
        $this->assertDatabaseCount('email_messages', 0);
        Queue::assertNothingPushed();
    }

    public function test_issue_hashes_token_encrypts_outbox_and_expires_in_48_hours(): void
    {
        $this->simulateReadiness();
        $this->actingAs($this->admin);
        $invitation = $this->issue(['email' => strtoupper(self::EMAIL)]);
        $message = $this->message($invitation);
        $token = $this->token($invitation);
        self::assertSame(self::EMAIL, $invitation->email);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/D', $token);
        self::assertSame(hash('sha256', $token), $invitation->token_hash);
        self::assertSame(now()->timestamp, Carbon::parse($invitation->issued_at)->timestamp);
        self::assertSame(48 * 3600, Carbon::parse($invitation->expires_at)->timestamp - Carbon::parse($invitation->issued_at)->timestamp);
        self::assertStringNotContainsString($token, (string) $message->getRawOriginal('payload_ciphertext'));
        self::assertStringNotContainsString($token, $message->toJson());
        self::assertSame(self::EMAIL, $message->recipient_email);
        self::assertSame('pending', $message->status->value);
        self::assertSame(Carbon::parse($invitation->expires_at)->timestamp, $message->expires_at->timestamp);
        Queue::assertPushed(SendCommitteeInvitation::class, fn ($job) => $job->messageId === (int) $message->id && !str_contains(serialize($job), $token));
        Queue::assertPushed(SendCommitteeInvitation::class, 1);
        Mail::assertNothingSent();
        $this->assertDatabaseHas('audit_logs', ['action' => 'personnel.invitation_issued', 'subject_id' => $invitation->public_id]);
        $this->assertNoActivation();
    }

    public function test_duplicate_invitation_and_existing_account_are_rejected(): void
    {
        $this->simulateReadiness();
        $this->actingAs($this->admin);
        $this->issue();
        $this->postJson(self::ADMIN_URL, $this->fields(['email' => strtoupper(self::EMAIL)]))->assertUnprocessable()->assertJsonValidationErrors('invitation');
        $this->personnel('committee', 'existing@example.invalid');
        $this->postJson(self::ADMIN_URL, $this->fields(['email' => 'EXISTING@example.invalid']))->assertUnprocessable()->assertJsonValidationErrors('invitation');
        $this->assertDatabaseCount('committee_invitations', 1);
        $this->assertDatabaseCount('email_messages', 1);
        Queue::assertPushed(SendCommitteeInvitation::class, 1);
    }

    public function test_resend_replaces_token_and_revocation_cancels_pending_mail(): void
    {
        $this->simulateReadiness();
        $this->actingAs($this->admin);
        $old = $this->issue();
        $oldToken = $this->token($old);
        $oldMail = $this->message($old);
        $this->postJson(self::ADMIN_URL.'/'.$old->id.'/resend', $this->confirm())->assertRedirect(self::ADMIN_URL);
        $new = DB::table('committee_invitations')->latest('id')->first();
        $newToken = $this->token($new);
        self::assertNotSame($old->id, $new->id);
        self::assertNotSame($oldToken, $newToken);
        self::assertSame((int) $oldMail->id, $this->message($new)->resend_of_id);
        $this->assertDatabaseHas('committee_invitations', ['id' => $old->id, 'revoked_by' => $this->admin->id]);
        $this->assertDatabaseHas('email_messages', ['id' => $oldMail->id, 'status' => 'cancelled', 'payload_ciphertext' => null]);
        $this->postJson(self::ADMIN_URL.'/'.$new->id.'/revoke', $this->confirm())->assertRedirect(self::ADMIN_URL);
        $this->assertDatabaseHas('email_messages', ['committee_invitation_id' => $new->id, 'status' => 'cancelled', 'payload_ciphertext' => null]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'personnel.invitation_revoked', 'subject_id' => $new->public_id]);
        Queue::assertPushed(SendCommitteeInvitation::class, 2);
        $this->guest();
        $this->postJson(self::GUEST_URL.$old->public_id,['operation'=>'check_link','token'=>$oldToken])->assertStatus(422)->assertJsonPath('message','This invitation is no longer valid. Contact the organizer.');
        $this->post(self::GUEST_URL.$old->public_id, $this->activation($oldToken))->assertStatus(422);
        $this->post(self::GUEST_URL.$new->public_id, $this->activation($newToken))->assertStatus(422);
        $this->assertNoActivation();
    }

    public function test_activation_rejects_invalid_expired_weak_password_and_missing_policy(): void
    {
        $this->simulateReadiness();
        $this->actingAs($this->admin);
        $invitation = $this->issue();
        $token = $this->token($invitation);
        $url = self::GUEST_URL.$invitation->public_id;
        $this->guest();
        $page = $this->get($url)->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')->assertHeader('X-Frame-Options', 'DENY');
        self::assertStringContainsString('no-store', $page->headers->get('Cache-Control'));
        $page->assertSee('Set your password')->assertDontSee($token)->assertDontSee('TEST ONLY privacy notice')
            ->assertDontSee('name="acknowledge"', false)->assertDontSee('name="policy_id"', false)
            ->assertDontSee('name="policy_hash"', false)->assertDontSee('Return to personnel login');
        $this->post($url, $this->activation(str_repeat('0', 64)))->assertStatus(422);
        $this->post($url, $this->activation($token, ['password' => 'weak', 'password_confirmation' => 'weak']))->assertStatus(422);
        $this->post($url, $this->activation($token, ['password_confirmation' => 'different']))->assertStatus(422);
        DB::table('privacy_policies')->where('id', $this->policy)->update(['status' => 'retired', 'retired_at' => now()]);
        $this->post($url, $this->activation($token))->assertStatus(422);
        $this->publishPrivacy(2);
        $this->travel(48)->hours();
        $this->post($url, $this->activation($token))->assertStatus(422);
        $this->assertDatabaseHas('committee_invitations', ['id' => $invitation->id, 'accepted_at' => null]);
        $this->assertNoActivation();
    }

    public function test_activation_sets_password_and_login_requires_current_privacy_acknowledgment(): void
    {
        $this->simulateReadiness();
        $this->actingAs($this->admin);
        $invitation = $this->issue(['committee_role' => 'competition_committee']);
        $token = $this->token($invitation);
        $url = self::GUEST_URL.$invitation->public_id;
        $this->guest();
        $password = 'Aa1!'.str_repeat('b', 80).'Z9!';
        $data = $this->activation($token, ['password' => $password, 'password_confirmation' => $password]);
        $this->postJson($url, ['operation'=>'check_link','token'=>$token])->assertOk()->assertJsonPath('valid',true);
        $this->assertNoActivation();
        $this->post($url, $data)->assertRedirect(route('login'));
        $user = DB::table('users')->where('email', self::EMAIL)->sole();
        self::assertSame('committee', $user->account_type);
        self::assertTrue((bool) $user->is_active);
        self::assertNotNull($user->email_verified_at);
        self::assertSame('argon2id', password_get_info($user->password)['algoName']);
        self::assertTrue(Hash::check($password, $user->password));
        self::assertFalse(Hash::check(substr($password, 0, 72), $user->password));
        $this->assertDatabaseHas('edition_memberships', ['user_id' => $user->id, 'congress_edition_id' => $this->edition, 'committee_role' => 'competition_committee', 'is_active' => true]);
        $this->assertDatabaseMissing('privacy_acknowledgments', ['user_id' => $user->id]);
        $this->assertDatabaseHas('committee_invitations', ['id' => $invitation->id, 'accepted_by' => $user->id]);
        $this->assertDatabaseHas('email_messages', ['committee_invitation_id' => $invitation->id, 'status' => 'cancelled', 'payload_ciphertext' => null]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'personnel.invitation_accepted', 'actor_user_id' => $user->id]);
        $this->assertGuest('web');
        $this->postJson($url, ['operation'=>'check_link','token'=>$token])->assertStatus(422)->assertJsonPath('valid',false)->assertJsonPath('message','This invitation link has already been used. Your account is already activated. Please sign in.');
        $this->post($url, $data)->assertStatus(422);
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('edition_memberships', 1);
        $this->assertDatabaseCount('privacy_acknowledgments', 1);
        // Policy publication after invitation/activation must be honored on first login.
        $oldPolicy = $this->policy; $oldHash = $this->policyHash;
        DB::table('privacy_policies')->where('id', $oldPolicy)->update(['status' => 'retired', 'retired_at' => now()]);
        $this->publishPrivacy(2);
        $session = $this->app['session']->driver();
        $session->save();
        $this->withCookie($session->getName(), $session->getId())->withCredentials();
        $credentials = ['email' => self::EMAIL, 'password' => $password];
        $this->postJson('/login', $credentials)->assertUnprocessable()->assertJsonValidationErrors('acknowledge');
        $this->postJson('/login', $credentials + ['acknowledge'=>true, 'policy_id'=>$oldPolicy, 'policy_hash'=>$oldHash])->assertUnprocessable()->assertJsonValidationErrors('acknowledge');
        $this->assertGuest('web');
        $this->assertDatabaseMissing('privacy_acknowledgments', ['user_id' => $user->id]);
        $this->postJson('/login', $credentials + ['acknowledge'=>true, 'policy_id'=>$this->policy, 'policy_hash'=>$this->policyHash])->assertOk()->assertJsonPath('two_factor', false);
        $this->assertAuthenticated('web');
        $this->assertDatabaseHas('privacy_acknowledgments', ['user_id'=>$user->id, 'privacy_policy_id'=>$this->policy, 'policy_content_hash'=>$this->policyHash, 'context'=>'personnel_login']);
        $this->assertDatabaseCount('privacy_acknowledgments', 2);
    }

    public function test_link_check_rejects_invalid_and_expired_links_without_password(): void
    {
        $this->simulateReadiness();
        $this->actingAs($this->admin);
        $invitation=$this->issue(); $token=$this->token($invitation);
        $url=self::GUEST_URL.$invitation->public_id;
        $this->guest();
        $this->postJson($url,['operation'=>'check_link','token'=>str_repeat('0',64)])->assertStatus(422)->assertJsonPath('message','This invitation link is invalid.');
        $this->postJson($url,['operation'=>'check_link','token'=>$token])->assertOk()->assertJsonPath('valid',true);
        $this->travel(48)->hours();
        $this->postJson($url,['operation'=>'check_link','token'=>$token])->assertStatus(422)->assertJsonPath('message','This invitation has expired. Contact the organizer.');
        $this->assertNoActivation();
    }

    public function test_guest_and_authenticated_committee_cannot_issue_invitations(): void
    {
        $this->simulateReadiness();
        $this->postJson(self::ADMIN_URL, $this->fields())->assertUnauthorized();
        $committee = $this->personnel('committee', 'committee@example.invalid');
        $this->acknowledge($committee);
        $session = $this->app['session']->driver();
        $session->invalidate();
        $session->regenerateToken();
        $this->actingAs($committee, 'web');
        $guard = $this->app['auth']->guard('web');
        $session->put($guard->getName(), $committee->getAuthIdentifier());
        $session->put(PersonnelManagement::SESSION_GENERATION, (int) $committee->session_generation);
        $session->save();
        $this->withCookie($session->getName(), $session->getId())->withCredentials();
        $this->getJson(self::ADMIN_URL)->assertForbidden();
        $this->postJson(self::ADMIN_URL, $this->fields())->assertForbidden();
        $this->assertAuthenticatedAs($committee, 'web');
        $this->assertDatabaseCount('committee_invitations', 0);
        $this->assertDatabaseCount('email_messages', 0);
        Queue::assertNothingPushed();
    }
}
