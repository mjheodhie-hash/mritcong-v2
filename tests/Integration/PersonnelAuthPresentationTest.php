<?php

namespace Tests\Integration;

use App\Http\Middleware\HandleInertiaRequests;
use App\Services\PersonnelPrivacy;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Fortify\Fortify;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

final class PersonnelAuthPresentationTest extends IntegrationTestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function loginPage(): array
    {
        return $this->get('/login', ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request())])
            ->assertOk()->assertJsonPath('component', 'auth/login')->json('props');
    }

    private function fixture(): array
    {
        $admin = DB::table('users')->insertGetId([
            'name' => 'TEST ONLY admin', 'email' => 'auth-presentation@example.invalid',
            'password' => Hash::make('Integration-only!42'), 'email_verified_at' => now(),
            'account_type' => 'super_admin', 'is_active' => true, 'session_generation' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $content = 'TEST ONLY <b>escaped policy</b>';
        $hash = hash('sha256', $content);
        $id = DB::table('privacy_policies')->insertGetId([
            'audience' => 'personnel', 'version' => 1, 'title' => 'TEST ONLY notice',
            'content' => $content, 'content_hash' => $hash, 'status' => 'published',
            'created_by' => $admin, 'published_by' => $admin, 'published_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return [$admin, $id, $hash, $content];
    }

    private function credentials(int $id, string $hash): array
    {
        return ['email' => 'auth-presentation@example.invalid', 'password' => 'Integration-only!42', 'acknowledge' => true, 'policy_id' => $id, 'policy_hash' => $hash];
    }

    public function test_privacy_page_fails_closed_when_no_policy_exists(): void
    {
        $this->get('/personnel/privacy')->assertStatus(503)
            ->assertSee('Personnel Privacy Notice')->assertSee('MRITCONG')
            ->assertSee('not available')->assertDontSee('name="acknowledge"', false);
        self::assertNull($this->loginPage()['privacyPolicy']);
        $this->postJson('/login', ['email' => 'auth-presentation@example.invalid', 'password' => 'Integration-only!42'])->assertUnprocessable()->assertJsonValidationErrors('acknowledge');
        $this->assertDatabaseCount('privacy_acknowledgments', 0);
    }

    public function test_branded_privacy_page_preserves_explicit_acknowledgment_and_escaped_policy(): void
    {
        [$admin, $id, $hash, $content] = $this->fixture();
        $this->get('/personnel/privacy')->assertOk()->assertSee('/brand/mritc-logo.webp')
            ->assertSee($content)->assertDontSee('<b>escaped policy</b>', false)
            ->assertDontSee('Version 1')
            ->assertSee('name="acknowledge" value="1" required', false)
            ->assertSee('name="policy_hash" value="'.$hash.'"', false);
        $this->post('/personnel/privacy', ['policy_id' => $id, 'policy_hash' => $hash])->assertSessionHasErrors('acknowledge');
        $this->post('/personnel/privacy', ['policy_id' => $id, 'policy_hash' => $hash, 'acknowledge' => '1'])->assertRedirect('/login');
        $this->assertDatabaseCount('privacy_acknowledgments', 0); // Guest ticket, not an identity acknowledgment.
    }

    public function test_inline_notice_is_current_and_missing_or_forged_acknowledgment_is_rejected(): void
    {
        [$admin, $id, $hash, $content] = $this->fixture();
        self::assertSame(['id' => (int) $id, 'version' => 1, 'title' => 'TEST ONLY notice', 'content' => $content, 'hash' => $hash], $this->loginPage()['privacyPolicy']);
        $privacy = app(PersonnelPrivacy::class);
        $this->withSession([PersonnelPrivacy::TICKET => $privacy->ticket($privacy->current())]);
        $payload = $this->credentials($id, $hash);
        $this->postJson('/login', array_diff_key($payload, ['acknowledge' => true]))->assertUnprocessable()->assertJsonValidationErrors('acknowledge');
        $this->postJson('/login', array_replace($payload, ['policy_hash' => str_repeat('0', 64)]))->assertUnprocessable()->assertJsonValidationErrors('acknowledge');
        $this->assertGuest('web');
        $this->assertDatabaseCount('privacy_acknowledgments', 0);
    }

    public function test_inline_acknowledgment_is_recorded_only_after_valid_credentials(): void
    {
        [$admin, $id, $hash] = $this->fixture();
        $payload = $this->credentials($id, $hash);
        $this->postJson('/login', array_replace($payload, ['password' => 'wrong-password']))->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertGuest('web');
        $this->assertDatabaseCount('privacy_acknowledgments', 0);
        $this->postJson('/login', $payload)->assertOk()->assertJsonPath('two_factor', false);
        $this->assertAuthenticated('web');
        $this->assertDatabaseHas('privacy_acknowledgments', ['user_id' => $admin, 'privacy_policy_id' => $id, 'policy_content_hash' => $hash, 'context' => 'personnel_login']);
        $this->assertDatabaseCount('privacy_acknowledgments', 1);
        $privacy = app(PersonnelPrivacy::class);
        self::assertTrue($privacy->record($admin, $privacy->ticket($privacy->current())));
        $this->assertDatabaseCount('privacy_acknowledgments', 1);
    }

    public function test_inline_acknowledgment_waits_for_two_factor_authentication(): void
    {
        [$admin, $id, $hash] = $this->fixture();
        $recovery = 'TESTONLY-inline-recovery';
        DB::table('users')->where('id', $admin)->update([
            'two_factor_secret' => Fortify::currentEncrypter()->encrypt('JBSWY3DPEHPK3PXP'),
            'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt(json_encode([$recovery], JSON_THROW_ON_ERROR)),
            'two_factor_confirmed_at' => now(),
        ]);
        $this->postJson('/login', $this->credentials($id, $hash))->assertOk()->assertJsonPath('two_factor', true);
        $this->assertGuest('web');
        $this->assertDatabaseCount('privacy_acknowledgments', 0);
        $session = $this->app['session']->driver();
        $this->withCookie($session->getName(), $session->getId())->withCredentials();
        $this->postJson('/two-factor-challenge', ['recovery_code' => $recovery])->assertNoContent();
        $this->assertAuthenticated('web');
        $this->assertDatabaseHas('privacy_acknowledgments', ['user_id' => $admin, 'privacy_policy_id' => $id, 'policy_content_hash' => $hash]);
        $this->assertDatabaseCount('privacy_acknowledgments', 1);
    }
}
