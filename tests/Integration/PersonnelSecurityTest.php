<?php

namespace Tests\Integration;

use App\Models\User;
use App\Services\PersonnelManagement;
use App\Services\PersonnelPrivacy;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;

final class PersonnelSecurityTest extends IntegrationTestCase
{
    use DatabaseTransactions;

    private const URL = '/admin/personnel';
    private const PASSWORD = 'Integration-only!42';
    private const REG = 'registration_committee';
    private const COMP = 'competition_committee';
    private User $admin;
    private User $committee;
    private int $edition;
    private int $archived;
    private int $policy;
    private string $policyHash;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2035-01-10 10:00:00', 'Asia/Manila'));
        Mail::fake();
        Queue::fake();
        $this->admin = $this->personnel('super_admin', 'admin@example.invalid');
        $this->committee = $this->personnel('committee', 'committee@example.invalid');
        $this->publishPrivacy(1);
        $this->acknowledge($this->admin);
        $this->acknowledge($this->committee);
        $this->edition = $this->createEdition(101, true);
        $this->archived = $this->createEdition(100, false);
    }

    private function createEdition(int $number, bool $current): int
    {
        return DB::table('congress_editions')->insertGetId([
            'edition_number' => $number, 'year' => $current ? 2035 : 2034,
            'title' => 'TEST ONLY congress '.$number, 'slug' => 'integration-personnel-'.$number,
            'theme' => 'TEST ONLY', 'host_institution' => 'TEST ONLY', 'venue' => 'TEST ONLY',
            'congress_date'=>$current ? '2035-01-20' : '2034-01-20', 'capacity' => 100,
            'status' => $current ? 'published' : 'archived', 'is_current' => $current,
            'published_at' => now()->subYear(), 'archived_at' => $current ? null : now()->subMonth(),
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

    private function userRow(): object
    {
        return DB::table('users')->where('id', $this->committee->id)->sole();
    }

    private function membership(int $edition, string $role, bool $active = true): int
    {
        return DB::table('edition_memberships')->insertGetId([
            'user_id' => $this->committee->id, 'congress_edition_id' => $edition,
            'committee_role' => $role, 'is_active' => $active, 'assigned_by' => $this->admin->id,
            'activated_at' => now(), 'deactivated_at' => $active ? null : now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    // Start an independent simulated browser. Persist the session and cookie,
    // rather than only calling actingAs/withSession, because this suite uses database sessions.
    private function browser(?User $user = null, bool $privacyTicket = false): void
    {
        $guard = $this->app['auth']->guard('web');
        $guard->forgetUser();
        $session = $this->app['session']->driver();
        $session->invalidate();
        $session->regenerateToken();
        if ($user) {
            $this->actingAs($user->fresh(), 'web');
            $session->put($guard->getName(), $user->id);
            $session->put(PersonnelManagement::SESSION_GENERATION, (int) $user->fresh()->session_generation);
        }
        if ($privacyTicket) {
            $privacy = app(PersonnelPrivacy::class);
            $session->put(PersonnelPrivacy::TICKET, $privacy->ticket($privacy->current()));
        }
        $session->save();
        $this->withCookie($session->getName(), $session->getId())->withCredentials();
    }

    private function action(string $action, array $changes = [], ?int $userId = null)
    {
        return $this->postJson(self::URL.'/'.($userId ?? $this->committee->id).'/'.$action, array_replace([
            'generation' => (int) $this->userRow()->session_generation, 'current_password' => self::PASSWORD,
            'reason' => 'TEST ONLY personnel security', 'confirm' => true,
            'congress_edition_id' => $this->edition, 'committee_role' => self::REG,
        ], $changes));
    }

    private function change(string $action, array $changes = []): void
    {
        $generation = (int) $this->userRow()->session_generation;
        $this->action($action, $changes)->assertRedirect(self::URL);
        self::assertSame($generation + 1, (int) $this->userRow()->session_generation);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'personnel.'.str_replace('-', '_', $action), 'actor_user_id' => $this->admin->id,
            'subject_id' => (string) $this->committee->id, 'result' => 'success',
        ]);
        // Keep the real route throttle enabled. Independent successful operations
        // are separated by a full simulated minute; no cache or middleware bypass.
        $this->travel(61)->seconds();
    }

    private function login(bool $twoFactor = false): void
    {
        $this->browser();
        $this->postJson('/login', ['email' => $this->committee->email, 'password' => self::PASSWORD, 'remember' => true, 'acknowledge' => true, 'policy_id' => $this->policy, 'policy_hash' => $this->policyHash])
            ->assertOk()->assertJsonPath('two_factor', $twoFactor);
        $session = $this->app['session']->driver();
        $this->withCookie($session->getName(), $session->getId())->withCredentials();
        if (!$twoFactor) {
            $this->assertAuthenticatedAs($this->committee, 'web');
            self::assertSame((int) $this->userRow()->session_generation, $session->get(PersonnelManagement::SESSION_GENERATION));
        }
    }

    private function savedSession(): array
    {
        $session = $this->app['session']->driver();
        $row = DB::table('sessions')->where('id', $session->getId())->first();
        self::assertNotNull($row);
        return (array) $row;
    }

    // Simulate an in-flight request that rewrites a session after its deletion.
    // Reuse the actual stored payload, not a newly constructed generation.
    private function replay(array $row): void
    {
        $this->app['auth']->guard('web')->forgetUser();
        $session = $this->app['session']->driver();
        $session->invalidate();
        DB::table('sessions')->updateOrInsert(['id' => $row['id']], $row);
        $this->withCookie($session->getName(), $row['id'])->withCredentials();
    }

    public function test_directory_is_admin_only_and_super_admin_is_protected(): void
    {
        $this->browser();
        $this->getJson(self::URL)->assertUnauthorized();
        $this->browser($this->committee);
        $this->getJson(self::URL)->assertForbidden();
        $this->action('deactivate')->assertForbidden();
        $this->assertAuthenticatedAs($this->committee, 'web');
        $this->browser($this->admin);
        $this->get(self::URL)->assertOk()->assertInertia(fn ($page) => $page
            ->component('admin/personnel-management')->where('admin.id', $this->admin->id)
            ->where('currentEdition.id', $this->edition)->has('personnel.data', 1)
            ->where('personnel.data.0.id', $this->committee->id)->missing('personnel.data.0.password')
            ->missing('personnel.data.0.remember_token'));
        $this->action('deactivate', ['generation' => 0], $this->admin->id)->assertNotFound();
        $this->assertDatabaseHas('users', ['id' => $this->admin->id, 'is_active' => true, 'session_generation' => 0]);
        $this->assertDatabaseCount('edition_memberships', 0);
        // More than one page: these are isolated fixtures, never actual personnel.
        $hash=$this->committee->getAuthPassword();
        foreach(range(1,31) as $i) DB::table('users')->insert(['name'=>sprintf('TEST ONLY list %02d',$i),'email'=>sprintf('list-%02d@example.invalid',$i),'password'=>$hash,'account_type'=>'committee','is_active'=>true,'email_verified_at'=>now(),'session_generation'=>0,'created_at'=>now(),'updated_at'=>now()]);
        $this->get(self::URL.'?list_search=TEST%20ONLY%20list&list_status=active&list_sort=asc&page=2')->assertOk()->assertInertia(fn($page)=>$page->where('personnel.total',31)->has('personnel.data',1)->where('personnel.data.0.name','TEST ONLY list 31')->where('listFilters.list_sort','asc'));
        $this->get(self::URL.'?list_search=list%2031&list_sort=desc')->assertOk()->assertInertia(fn($page)=>$page->where('personnel.total',1)->where('personnel.data.0.name','TEST ONLY list 31'));
        $this->get(self::URL.'?list_search=%25')->assertOk()->assertInertia(fn($page)=>$page->where('personnel.total',0));
        $this->getJson(self::URL.'?list_sort=invalid')->assertUnprocessable();
    }

    public function test_administrator_transfer_preserves_history_and_invalidates_both_accounts(): void
    {
        $current = $this->membership($this->edition, self::REG);
        $historical = $this->membership($this->archived, self::COMP);
        $url = self::URL.'/'.$this->committee->id.'/transfer-administrator';
        $data = ['generation' => 0, 'admin_generation' => 0, 'current_password' => self::PASSWORD, 'reason' => 'TEST ONLY turnover', 'confirm' => true];
        $this->browser($this->committee);
        $this->getJson(self::URL)->assertForbidden();
        $oldCommittee = $this->savedSession();
        $this->postJson($url, $data)->assertForbidden();
        $this->browser($this->admin);
        $this->get(self::URL)->assertOk();
        $oldAdmin = $this->savedSession();
        $this->postJson($url, array_replace($data, ['generation' => 99]))->assertUnprocessable();
        $this->postJson($url, array_replace($data, ['current_password' => 'wrong']))->assertUnprocessable();
        $this->assertDatabaseHas('users', ['id' => $this->admin->id, 'account_type' => 'super_admin', 'is_active' => true]);
        $this->travel(61)->seconds();
        $this->postJson($url, $data)->assertRedirect(route('login'));
        $this->assertGuest('web');
        $this->assertDatabaseHas('users', ['id' => $this->admin->id, 'account_type' => 'super_admin', 'is_active' => false, 'session_generation' => 1]);
        $this->assertDatabaseHas('users', ['id' => $this->committee->id, 'account_type' => 'super_admin', 'is_active' => true, 'session_generation' => 1]);
        self::assertSame(1, DB::table('users')->where('account_type', 'super_admin')->where('is_active', true)->count());
        $this->assertDatabaseHas('edition_memberships', ['id' => $current, 'is_active' => false]);
        $this->assertDatabaseHas('edition_memberships', ['id' => $historical, 'is_active' => true]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'personnel.administrator_archived', 'subject_id' => (string) $this->admin->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'personnel.administrator_activated', 'subject_id' => (string) $this->committee->id]);
        self::assertFalse(Gate::forUser($this->committee)->allows('mritcong.admin')); // old loaded committee model
        $this->replay($oldCommittee);
        $this->getJson(self::URL)->assertUnauthorized();
        $this->replay($oldAdmin);
        $this->getJson(self::URL)->assertUnauthorized();
        // Sign in using the recipient's original credentials, not an impersonated elevated session.
        $this->browser();
        $this->postJson('/login', ['email' => $this->committee->email, 'password' => self::PASSWORD, 'acknowledge' => true, 'policy_id' => $this->policy, 'policy_hash' => $this->policyHash])->assertOk();
        $session = $this->app['session']->driver();
        $this->withCookie($session->getName(), $session->getId())->withCredentials();
        $this->get(self::URL)->assertOk()->assertInertia(fn ($page) => $page->where('admin.id', $this->committee->id)->where('archivedAdministrators.0.id', $this->admin->id));
        $this->travel(61)->seconds();
        $this->postJson(self::URL.'/'.$this->admin->id.'/transfer-administrator', array_replace($data, ['generation' => 1, 'admin_generation' => 1]))->assertRedirect(route('login'));
        $this->assertDatabaseHas('users', ['id' => $this->admin->id, 'account_type' => 'super_admin', 'is_active' => true, 'session_generation' => 2]);
        $this->assertDatabaseHas('users', ['id' => $this->committee->id, 'account_type' => 'super_admin', 'is_active' => false, 'session_generation' => 2]);
        self::assertSame(1, DB::table('users')->where('account_type', 'super_admin')->where('is_active', true)->count());
        $this->replay($oldAdmin);
        $this->getJson(self::URL)->assertUnauthorized();
        $this->assertDatabaseCount('users', 2);
    }

    public function test_sensitive_actions_require_confirmation_password_and_current_generation(): void
    {
        $this->browser($this->admin);
        $this->action('deactivate', ['confirm' => false])->assertUnprocessable()->assertJsonValidationErrors('confirm');
        $this->action('deactivate', ['current_password' => 'wrong'])->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->action('deactivate', ['reason' => ''])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->action('deactivate', ['generation' => 7])->assertUnprocessable()->assertJsonValidationErrors('personnel');
        $this->action('assign', ['committee_role' => 'super_admin'])->assertUnprocessable()->assertJsonValidationErrors('committee_role');
        $this->action('unknown')->assertNotFound();
        self::assertTrue((bool) $this->userRow()->is_active);
        self::assertSame(0, (int) $this->userRow()->session_generation);
        $this->assertDatabaseCount('edition_memberships', 0);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'personnel.deactivate']);
    }

    public function test_audit_scope_filters_counts_and_role_changes_are_isolated(): void
    {
        $membership=$this->membership($this->edition,self::REG);
        $colleague=$this->personnel('committee','audit-colleague@example.invalid');
        $other=$this->personnel('committee','audit-other@example.invalid');
        foreach ([[$colleague,self::REG],[$other,self::COMP]] as [$person,$role]) {
            DB::table('edition_memberships')->insert(['user_id'=>$person->id,'congress_edition_id'=>$this->edition,'committee_role'=>$role,'is_active'=>true,'assigned_by'=>$this->admin->id,'activated_at'=>now()->subMinute(),'created_at'=>now(),'updated_at'=>now()]);
        }
        $write=function($person,?string $role,string $module,string $action,?int $edition,string $type='personnel') {
            DB::table('audit_logs')->insert(['public_id'=>(string)Str::uuid(),'congress_edition_id'=>$edition,'actor_user_id'=>$person?->id,'actor_type'=>$type,'actor_role'=>$role,'module'=>$module,'action'=>$action,'result'=>'success','reason'=>'TEST ONLY private evidence','occurred_at'=>now()]);
        };
        $write($colleague,self::REG,'registration','test.own',$this->edition);
        $write($colleague,'committee','registration','test.legacy',$this->edition);
        $write($other,self::COMP,'competition','test.other',$this->edition);
        $write($this->admin,'super_admin','registration','test.admin',$this->edition);
        $write($colleague,self::REG,'registration','test.archived',$this->archived);
        $write($colleague,null,'registration','test.unknown',$this->edition);
        $write(null,null,'registration','test.public',$this->edition,'public');
        $headers=['X-Inertia'=>'true','X-Inertia-Version'=>(string)app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())];
        $this->browser($this->committee);
        $this->getJson('/admin/audit-logs')->assertForbidden();
        $page=$this->get('/manage/audit-logs',$headers)->assertOk()->assertJsonPath('props.committeeRole',self::REG)->assertJsonPath('props.rows.total',2)->assertJsonPath('props.modules',['registration'])->assertJsonPath('props.editions',[])->json('props.rows.data');
        self::assertEqualsCanonicalizing(['test.own','test.legacy'],array_column($page,'action'));
        foreach($page as $row){self::assertArrayNotHasKey('reason',$row);self::assertArrayNotHasKey('metadata',$row);}
        $this->get('/manage/audit-logs?search=test.other&module=competition',$headers)->assertOk()->assertJsonPath('props.rows.total',0);
        $this->get('/manage/audit-logs?page=2',$headers)->assertOk()->assertJsonPath('props.rows.total',2)->assertJsonPath('props.rows.data',[]);
        $this->getJson('/manage/audit-logs?edition='.$this->archived)->assertForbidden();
        $this->travel(61)->seconds();
        DB::table('edition_memberships')->where('id',$membership)->update(['is_active'=>false,'deactivated_at'=>now()]);
        $this->membership($this->edition,self::COMP);
        $this->browser($this->committee);
        $this->get('/manage/audit-logs',$headers)->assertOk()->assertJsonPath('props.committeeRole',self::COMP)->assertJsonPath('props.rows.total',1)->assertJsonPath('props.rows.data.0.action','test.other');
        $this->browser($this->admin);
        $this->get('/admin/audit-logs?search=test.',$headers)->assertOk()->assertJsonPath('props.rows.total',7);
        $this->getJson('/manage/audit-logs')->assertForbidden();
    }

    public function test_current_assignment_role_isolation_reassignment_and_archived_protection(): void
    {
        $historical = $this->membership($this->archived, self::REG);
        $this->browser($this->admin);
        $this->action('assign', ['congress_edition_id' => $this->archived])->assertUnprocessable()->assertJsonValidationErrors('personnel');
        $this->change('assign');
        $reg = DB::table('edition_memberships')->where('congress_edition_id', $this->edition)->sole();
        $gate = Gate::forUser($this->committee);
        self::assertTrue($gate->allows('mritcong.workspace'));
        self::assertTrue($gate->allows('mritcong.registration.manage', $this->edition));
        self::assertTrue($gate->allows('mritcong.attendance.manage', $this->edition));
        self::assertFalse($gate->allows('mritcong.competition.manage', $this->edition));
        self::assertFalse($gate->allows('mritcong.registration.view', $this->archived));
        self::assertFalse($gate->allows('mritcong.finance.reconcile', $this->edition));
        $this->action('assign')->assertUnprocessable()->assertJsonValidationErrors('personnel');
        $this->change('assign', ['committee_role' => self::COMP]);
        $this->assertDatabaseHas('edition_memberships', ['id' => $reg->id, 'is_active' => false]);
        self::assertFalse($gate->allows('mritcong.registration.manage', $this->edition));
        self::assertTrue($gate->allows('mritcong.competition.manage', $this->edition));
        self::assertSame(1, DB::table('edition_memberships')->where('congress_edition_id', $this->edition)->where('is_active', true)->count());
        $this->change('revoke-membership', ['committee_role' => self::COMP]);
        self::assertFalse($gate->allows('mritcong.workspace'));
        $this->assertDatabaseHas('edition_memberships', ['id' => $historical, 'is_active' => true]);
        $this->assertDatabaseCount('edition_memberships', 3);
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('committee_invitations', 0);
        Queue::assertNothingPushed();
    }

    public function test_deactivation_restoration_preserves_history_and_requires_new_assignment(): void
    {
        $active = $this->membership($this->edition, self::REG);
        $archived = $this->membership($this->archived, self::COMP);
        $this->browser($this->admin);
        $this->change('deactivate');
        self::assertFalse((bool) $this->userRow()->is_active);
        self::assertNotNull($this->userRow()->deactivated_at);
        $this->assertDatabaseHas('edition_memberships', ['id' => $active, 'is_active' => false]);
        $this->assertDatabaseHas('edition_memberships', ['id' => $archived, 'is_active' => true]);
        self::assertFalse(Gate::forUser($this->committee)->allows('mritcong.workspace'));
        $this->action('assign')->assertUnprocessable()->assertJsonValidationErrors('personnel');
        $this->browser(null, true);
        $this->postJson('/login', ['email' => $this->committee->email, 'password' => self::PASSWORD, 'acknowledge' => true, 'policy_id' => $this->policy, 'policy_hash' => $this->policyHash])->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertGuest('web');
        $this->browser($this->admin);
        $this->change('restore');
        self::assertTrue((bool) $this->userRow()->is_active);
        self::assertNull($this->userRow()->deactivated_at);
        self::assertFalse(Gate::forUser($this->committee)->allows('mritcong.workspace'));
        $this->assertDatabaseHas('edition_memberships', ['id' => $active, 'is_active' => false]);
        $this->change('assign');
        $this->assertDatabaseHas('edition_memberships', ['id' => $active, 'is_active' => true]);
        $this->assertDatabaseHas('edition_memberships', ['id' => $archived, 'is_active' => true]);
        self::assertTrue(Gate::forUser($this->committee)->allows('mritcong.workspace'));
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('edition_memberships', 2);
        $this->assertDatabaseHas('privacy_acknowledgments', ['user_id' => $this->committee->id, 'privacy_policy_id' => $this->policy]);
    }

    public function test_real_login_sets_generation_and_requires_current_membership(): void
    {
        $this->login();
        self::assertNotNull($this->userRow()->last_login_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'personnel.login', 'actor_user_id' => $this->committee->id]);
        self::assertFalse($this->app['auth']->guard('web')->viaRemember());
        $this->getJson('/dashboard')->assertForbidden();
        $this->membership($this->edition, self::REG);
        $this->get('/dashboard')->assertOk();
        $row = $this->savedSession();
        self::assertSame($this->committee->id, (int) $row['user_id']);
        $this->assertDatabaseHas('privacy_acknowledgments', ['user_id' => $this->committee->id, 'context' => 'personnel_login']);
    }

    public function test_revocation_deletes_sessions_reset_tokens_and_rejects_replayed_generation(): void
    {
        $this->membership($this->edition, self::REG);
        $this->login();
        $this->get('/dashboard')->assertOk();
        $stale = $this->savedSession();
        $oldToken = $this->userRow()->remember_token;
        $this->browser($this->admin);
        // Keep an independent stored session for the administrator to revoke.
        DB::table('sessions')->updateOrInsert(['id' => $stale['id']], $stale);
        DB::table('password_reset_tokens')->insert(['email' => $this->committee->email, 'token' => Hash::make('TEST ONLY reset'), 'created_at' => now()]);
        $this->change('revoke-sessions');
        $this->assertDatabaseMissing('sessions', ['id' => $stale['id']]);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $this->committee->email]);
        self::assertNotSame($oldToken, $this->userRow()->remember_token);
        $this->replay($stale);
        $this->getJson('/dashboard')->assertUnauthorized();
        $this->assertGuest('web');
        $this->login();
        $this->get('/dashboard')->assertOk();
        self::assertSame(1, (int) $this->userRow()->session_generation);
        // A session from generation 1 must stay invalid after deactivate + restore.
        $beforeRestore = $this->savedSession();
        $this->browser($this->admin);
        $this->change('deactivate');
        $this->change('restore');
        $this->change('assign');
        $this->replay($beforeRestore);
        $this->getJson('/dashboard')->assertUnauthorized();
        $this->assertGuest('web');
        $this->login();
        $this->get('/dashboard')->assertOk();
        self::assertSame(4, (int) $this->userRow()->session_generation);
    }

    public function test_password_recovery_uses_restricted_outbox_and_single_use_reset(): void
    {
        DB::table('congress_editions')->where('id',$this->edition)->update(['slug'=>'qa-recovery']);
        $this->membership($this->edition,self::REG);
        config(['app.url'=>'https://mritcong.example.com','app.debug'=>false,'mritcong-delivery.enabled'=>true,'mail.from.address'=>'sender@example.invalid','mail.from.name'=>'TEST ONLY',
            'mail.default'=>'array','mail.mailers'=>['array'=>['transport'=>'array'],'brevo'=>['transport'=>'brevo','key'=>'TEST ONLY']],
            'mail.qa'=>['enabled'=>true,'edition_slug'=>'qa-recovery','recipients'=>$this->committee->email,'not_before'=>now()->utc()->subMinute()->format('Y-m-d\TH:i:s\Z')]]);
        $subject='Reset for {{recipient_name}}';
        $body=\App\Services\EmailTemplateContent::encode('password_reset',$subject,'TEST ONLY extra recovery instructions','TEST ONLY support','#032902','TEST ONLY heading','');
        $template=DB::table('email_template_versions')->insertGetId(['template_key'=>'password_reset','version'=>1,'subject_template'=>$subject,'body_template'=>$body,'status'=>'published','created_by'=>$this->admin->id,'published_by'=>$this->admin->id,'published_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
        $this->login();$stale=$this->savedSession();$this->browser();
        DB::table('sessions')->updateOrInsert(['id'=>$stale['id']],$stale);
        $generic=$this->postJson('/forgot-password',['email'=>'unknown@example.invalid'])->assertOk()->json('message');
        self::assertIsString($generic);
        $this->postJson('/forgot-password',['email'=>$this->admin->email])->assertOk()->assertJsonPath('message',$generic);
        $this->assertDatabaseCount('password_reset_tokens',0);
        $this->postJson('/forgot-password',['email'=>$this->committee->email])->assertOk()->assertJsonPath('message',$generic);
        $mail=DB::table('email_messages')->where('kind','password_reset')->sole();
        self::assertSame($this->committee->email,$mail->recipient_email);
        self::assertSame('pending',$mail->status);
        $secret=json_decode(\Illuminate\Support\Facades\Crypt::decryptString($mail->payload_ciphertext),true,512,JSON_THROW_ON_ERROR);
        $token=$secret['token'];
        self::assertTrue(Hash::check($token,DB::table('password_reset_tokens')->where('email',$this->committee->email)->sole()->token));
        self::assertStringNotContainsString($token,$mail->payload_ciphertext);
        $content=app(\App\Services\CongressDelivery::class)->content($mail);
        self::assertStringContainsString('/reset-password/continue#token='.$token,$content['body']);
        self::assertSame($template,(int)$mail->email_template_version_id);
        self::assertSame('TEST ONLY support',$mail->sender_name);
        self::assertSame('Reset for '.$this->committee->name,$content['subject']);
        self::assertStringContainsString('TEST ONLY extra recovery instructions',$content['body']);
        self::assertStringContainsString('can only be used once',$content['body']);
        self::assertStringContainsString('href="https://mritcong.example.com/reset-password/continue#token='.$token,$content['html']);
        self::assertStringContainsString('Reset password</a>',$content['html']);
        self::assertStringContainsString('max-width:600px',$content['html']);
        self::assertStringContainsString('TEST ONLY heading',$content['html']);
        self::assertStringNotContainsString('<!-- MRITCONG_ACTION -->',$content['html']);
        DB::table('email_template_versions')->where('id',$template)->update(['status'=>'retired','retired_at'=>now(),'updated_at'=>now()]);
        self::assertSame($content,app(\App\Services\CongressDelivery::class)->content($mail));
        $this->postJson('/forgot-password',['email'=>$this->committee->email])->assertOk()->assertJsonPath('message',$generic);
        $this->assertDatabaseCount('email_messages',1);
        $password='Replacement-only!42';
        $data=['email'=>$this->committee->email,'token'=>$token,'password'=>$password,'password_confirmation'=>$password];
        $this->postJson('/reset-password',array_replace($data,['password'=>'weak','password_confirmation'=>'weak']))->assertUnprocessable();
        $this->postJson('/reset-password',array_replace($data,['token'=>str_repeat('0',64)]))->assertUnprocessable();
        $this->travel(61)->minutes();
        $this->postJson('/reset-password',$data)->assertUnprocessable();
        self::assertNull(app(\App\Services\CongressDelivery::class)->content($mail));
        $this->postJson('/forgot-password',['email'=>$this->committee->email])->assertOk()->assertJsonPath('message',$generic);
        $new=DB::table('email_messages')->where('kind','password_reset')->latest('id')->first();
        $defaultContent=app(\App\Services\CongressDelivery::class)->content($new);
        self::assertNotNull($defaultContent);
        self::assertStringContainsString('Reset password</a>',$defaultContent['html']);
        self::assertStringContainsString('max-width:600px',$defaultContent['html']);
        $data['token']=json_decode(\Illuminate\Support\Facades\Crypt::decryptString($new->payload_ciphertext),true,512,JSON_THROW_ON_ERROR)['token'];
        self::assertNotSame($token,$data['token']);
        $this->postJson('/reset-password',$data)->assertOk();
        self::assertTrue(Hash::check($password,$this->userRow()->password));
        self::assertSame(1,(int)$this->userRow()->session_generation);
        $this->assertDatabaseMissing('sessions',['id'=>$stale['id']]);
        $this->assertDatabaseCount('password_reset_tokens',0);
        $this->assertDatabaseHas('email_messages',['id'=>$new->id,'status'=>'cancelled','payload_ciphertext'=>null]);
        $this->assertDatabaseHas('audit_logs',['action'=>'personnel.password_reset','actor_type'=>'system','subject_id'=>(string)$this->committee->id]);
        $this->postJson('/reset-password',$data)->assertUnprocessable();
        $this->replay($stale);$this->getJson('/dashboard')->assertUnauthorized();
        $this->assertGuest('web');
    }

    public function test_console_administrator_recovery_preserves_identity_and_revokes_sessions(): void
    {
        $id=$this->admin->id; $service=app(PersonnelManagement::class);
        $before=DB::table('users')->where('id',$id)->sole();
        DB::table('sessions')->insert(['id'=>'test-recovery-session','user_id'=>$id,'payload'=>'TEST ONLY','last_activity'=>now()->timestamp]);
        DB::table('password_reset_tokens')->insert(['email'=>$before->email,'token'=>Hash::make('TEST ONLY'),'created_at'=>now()]);
        $new='Emergency-only!42';
        try {
            $service->recoverAdministratorPassword($this->committee->id,0,$this->committee->email,$new,'TEST ONLY incident recovery');
            self::fail('Committee account must not be recovered as administrator.');
        } catch (\Illuminate\Validation\ValidationException) {}
        $service->recoverAdministratorPassword($id,(int)$before->session_generation,$before->email,$new,'TEST ONLY incident recovery');
        $after=DB::table('users')->where('id',$id)->sole();
        self::assertTrue(Hash::check($new,$after->password));
        self::assertSame((int)$before->session_generation+1,(int)$after->session_generation);
        self::assertSame($before->email,$after->email);
        self::assertSame($before->email_verified_at,$after->email_verified_at);
        self::assertSame($before->two_factor_secret,$after->two_factor_secret);
        self::assertSame($before->two_factor_recovery_codes,$after->two_factor_recovery_codes);
        self::assertSame('super_admin',$after->account_type);
        self::assertSame(1,DB::table('users')->where('account_type','super_admin')->where('is_active',true)->count());
        $this->assertDatabaseMissing('sessions',['id'=>'test-recovery-session']);
        $this->assertDatabaseMissing('password_reset_tokens',['email'=>$before->email]);
        $this->assertDatabaseHas('audit_logs',['action'=>'personnel.administrator_emergency_recovery','actor_type'=>'system','subject_id'=>(string)$id]);
        try {
            $service->recoverAdministratorPassword($id,(int)$before->session_generation,$before->email,'Another-only!42','TEST ONLY stale recovery');
            self::fail('Stale generation must be rejected.');
        } catch (\Illuminate\Validation\ValidationException) {}
        self::assertTrue(Hash::check($new,DB::table('users')->where('id',$id)->value('password')));
    }

    public function test_pending_two_factor_challenge_cannot_survive_generation_change(): void
    {
        $this->membership($this->edition, self::REG);
        $recovery = 'TESTONLY-recovery-42';
        DB::table('users')->where('id', $this->committee->id)->update([
            'two_factor_secret' => Fortify::currentEncrypter()->encrypt('JBSWY3DPEHPK3PXP'),
            'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt(json_encode([$recovery], JSON_THROW_ON_ERROR)),
            'two_factor_confirmed_at' => now(),
        ]);
        $this->login(true);
        $this->assertGuest('web');
        $session = $this->app['session']->driver();
        self::assertSame($this->committee->id, (int) $session->get('login.id'));
        self::assertSame(0, $session->get(PersonnelManagement::CHALLENGE_GENERATION));
        $challenge = $this->savedSession();
        $this->browser($this->admin);
        $this->change('revoke-sessions');
        $this->replay($challenge);
        $this->postJson('/two-factor-challenge', ['recovery_code' => $recovery])->assertUnauthorized();
        $this->assertGuest('web');
        self::assertContains($recovery, $this->committee->fresh()->recoveryCodes());
        $this->login(true);
        self::assertSame(1, $this->app['session']->driver()->get(PersonnelManagement::CHALLENGE_GENERATION));
        $this->postJson('/two-factor-challenge', ['recovery_code' => $recovery])->assertNoContent();
        $this->assertAuthenticatedAs($this->committee, 'web');
        $session = $this->app['session']->driver();
        self::assertSame(1, $session->get(PersonnelManagement::SESSION_GENERATION));
        self::assertFalse($session->has(PersonnelManagement::CHALLENGE_GENERATION));
        self::assertNotContains($recovery, $this->committee->fresh()->recoveryCodes());
        $this->withCookie($session->getName(), $session->getId())->withCredentials();
        $this->get('/dashboard')->assertOk();
    }
    public function test_dashboard_admin_counts_and_past_congress_are_real(): void
    {
        $this->browser($this->admin);
        $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())];
        $this->get('/dashboard', $headers)->assertOk()->assertJsonPath('component', 'dashboard')
            ->assertJsonPath('props.workspace.role', 'system_administrator')
            ->assertJsonPath('props.workspace.currentCongress.id', $this->edition)
            ->assertJsonPath('props.workspace.configurationEditionId',$this->edition)
            ->assertJsonPath('props.workspace.competitions',[])
            ->assertJsonPath('props.competitionMetrics.approvedParticipants',0)
            ->assertJsonPath('props.stats.totalCongresses', 2)
            ->assertJsonPath('props.stats.pastCongresses', 1)
            ->assertJsonPath('props.stats.activeCongresses', 1)
            ->assertJsonPath('props.stats.committeeAccounts', 1)
            ->assertJsonPath('props.registrationMetrics.approvedAttendees',0)->assertJsonPath('props.competitionMetrics.entries',0)
            ->assertJsonPath('props.registrationCharts.statuses',[])->assertJsonPath('props.registrationCharts.roles',[])->assertJsonPath('props.registrationCharts.stages.0.kind','individual')->assertJsonPath('props.registrationCharts.stages.1.approved',0)->assertJsonPath('props.competitionCharts.statuses',[])->assertJsonPath('props.competitionCharts.contests',[])->assertJsonPath('props.competitionCharts.members',[])
            ->assertJsonPath('props.recentCongresses.0.id', $this->archived)
            ->assertJsonPath('props.history.0.id', $this->archived)->assertJsonPath('props.history.0.approved',0)->assertJsonPath('props.delivery.enabled',false);
        $date=DB::table('congress_editions')->where('id',$this->edition)->value('congress_date');
        $this->travelTo(\Illuminate\Support\Carbon::parse($date.' 12:00:00','Asia/Manila'));
        self::assertTrue(app(\App\Services\WorkspaceContext::class)->forUser($this->admin)['congressDay']);
        $this->travelTo(\Illuminate\Support\Carbon::parse($date.' 12:00:00','Asia/Manila')->addDay());
        self::assertFalse(app(\App\Services\WorkspaceContext::class)->forUser($this->admin)['congressDay']);
        $this->travelTo(Carbon::parse('2035-01-10 10:00:00', 'Asia/Manila'));
        $this->get('/admin/congress-editions/'.$this->edition.'/competitions',$headers)->assertOk()->assertJsonPath('props.configurationEditionId',$this->edition)->assertJsonPath('props.entries',null);
        $this->get('/admin/congress-editions/'.$this->edition.'/appearance',$headers)->assertOk()->assertJsonPath('props.configurationEditionId',$this->edition);
        $this->get('/manage/competitions')->assertRedirect('/admin/congress-editions/'.$this->edition.'/competitions');
        $this->get('/manage/competitions/export')->assertForbidden();
        $this->get('/manage/competitions/export?format=print')->assertForbidden();
        $this->get('/manage/competitions/export?format=xlsx')->assertForbidden();
        DB::table('congress_editions')->where('id', $this->edition)->update(['status' => 'archived', 'is_current' => false, 'archived_at' => now()]);
        $this->get('/dashboard', $headers)->assertOk()->assertJsonPath('props.workspace.currentCongress', null)->assertJsonPath('props.workspace.congressDay',false)
            ->assertJsonPath('props.stats.activeCongresses', 0)->assertJsonPath('props.stats.pastCongresses', 2)->assertJsonPath('props.registrationMetrics',null)->assertJsonPath('props.competitionMetrics',null);
    }

    public function test_dashboard_committee_is_scoped_to_its_current_role(): void
    {
        $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())];
        $this->browser($this->committee);
        $this->getJson('/dashboard')->assertForbidden();
        $membership = $this->membership($this->edition, self::REG);
        $this->get('/dashboard', $headers)->assertOk()->assertJsonPath('props.workspace.role', self::REG)
            ->assertJsonPath('props.workspace.currentCongress.id', $this->edition)
            ->assertJsonPath('props.stats', null)->assertJsonPath('props.recentCongresses', [])->assertJsonPath('props.registrationMetrics.present',0)->assertJsonPath('props.competitionMetrics',null)->assertJsonPath('props.competitionCharts',null)->assertJsonPath('props.registrationCharts.stages.0.present',0)->assertJsonPath('props.history',[])->assertJsonPath('props.delivery',null);
        $this->get('/manage/reports/xlsx?edition='.$this->archived)->assertForbidden();
        $this->get('/manage/reports/print?edition='.$this->archived)->assertForbidden();
        DB::table('edition_memberships')->where('id', $membership)->update(['is_active' => false, 'deactivated_at' => now()]);
        $this->membership($this->edition, self::COMP);
        $this->get('/dashboard', $headers)->assertOk()->assertJsonPath('props.workspace.role', self::COMP)
            ->assertJsonPath('props.stats', null)->assertJsonPath('props.recentCongresses', [])->assertJsonPath('props.registrationMetrics',null)->assertJsonPath('props.registrationCharts',null)->assertJsonPath('props.attendeeAnalytics',null)->assertJsonPath('props.competitionMetrics.entries',0)->assertJsonPath('props.competitionCharts.statuses',[])->assertJsonPath('props.competitionCharts.contests',[])->assertJsonPath('props.competitionCharts.members',[]);
        $this->getJson('/admin/congress-editions/'.$this->edition.'/competitions')->assertForbidden();
        $this->getJson('/admin/congress-editions/'.$this->edition.'/appearance')->assertForbidden();
        $this->getJson('/admin/congress-editions')->assertForbidden();
        $this->get('/manage/reports/xlsx')->assertForbidden();
        $this->get('/manage/reports/print')->assertForbidden();
        $this->get('/manage/reports/csv?view=submissions&columns[]=Reference')->assertForbidden();
    }
}
