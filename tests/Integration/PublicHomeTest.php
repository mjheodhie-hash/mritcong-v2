<?php

namespace Tests\Integration;

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class PublicHomeTest extends IntegrationTestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2035-01-10 10:00:00', 'Asia/Manila'));
    }

    private function page(): array
    {
        return $this->get('/', ['X-Inertia'=>'true', 'X-Inertia-Version'=>(string) app(HandleInertiaRequests::class)->version(request())])
            ->assertOk()->assertJsonPath('component','welcome')->json('props');
    }

    private function edition(int $number, string $status, bool $current = false, array $overrides = []): int
    {
        return DB::table('congress_editions')->insertGetId(array_replace([
            'edition_number'=>$number, 'year'=>2035, 'title'=>'TEST ONLY edition '.$number,
            'slug'=>'test-only-'.$number, 'status'=>$status, 'is_current'=>$current,
            'congress_date'=>'2035-01-20', 'theme'=>'TEST ONLY theme',
            'published_at'=>$status === 'draft' ? null : now(), 'archived_at'=>$status === 'archived' ? now() : null,
            'created_at'=>now(),'updated_at'=>now(),
        ], $overrides));
    }

    private function admin(): int
    {
        return DB::table('users')->insertGetId(['name'=>'TEST ONLY','email'=>'public-home-test@example.invalid',
            'password'=>Hash::make('Test-only-password!42'),'account_type'=>'super_admin','is_active'=>true,
            'email_verified_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
    }

    private function settings(int $edition, int $admin, int $version, string $status, array $extra = []): int
    {
        return DB::table('edition_settings')->insertGetId(array_replace([
            'congress_edition_id'=>$edition,'version'=>$version,'status'=>$status,'created_by'=>$admin,
            'published_by'=>$status === 'draft' ? null : $admin,'published_at'=>$status === 'draft' ? null : now(),
            'created_at'=>now(),'updated_at'=>now(),
        ],$extra));
    }

    public function test_configured_public_host_does_not_expose_personnel_routes(): void
    {
        config(['mritcong-access.public_host'=>'public.example.invalid','mritcong-access.personnel_host'=>'staff.example.invalid']);
        $this->get('http://public.example.invalid/')->assertOk();
        $this->get('http://public.example.invalid/track-registration')->assertOk();
        $this->get('http://public.example.invalid/login')->assertNotFound();
        $this->get('http://public.example.invalid/dashboard')->assertNotFound();
        $this->get('http://public.example.invalid/manage/attendee-status')->assertNotFound();
        $this->get('http://unknown.example.invalid/')->assertNotFound();
    }

    public function test_same_domain_login_remains_available_and_public_props_are_private(): void
    {
        config(['mritcong-access.public_host'=>'','mritcong-access.personnel_host'=>'']);
        $this->get('/login')->assertOk()->assertHeader('X-Robots-Tag','noindex, nofollow');
        $admin = $this->admin();
        $content='TEST ONLY separate personnel notice';
        DB::table('privacy_policies')->insert(['audience'=>'personnel','version'=>1,'title'=>'Personnel Privacy Policy','content'=>$content,'content_hash'=>hash('sha256',$content),'status'=>'published','created_by'=>$admin,'published_by'=>$admin,'published_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
        $privacy=app(\App\Services\PersonnelPrivacy::class);
        self::assertTrue($privacy->record($admin,$privacy->ticket($privacy->current())));
        $this->actingAs(\App\Models\User::findOrFail($admin));
        $page = $this->page();
        self::assertNull($page['auth']['user']);
        self::assertNull($page['workspace']);
        self::assertNull($page['workspaceNotice']);
    }

    public function test_legacy_combined_notice_never_leaks_personnel_content_to_public(): void
    {
        $admin = $this->admin();
        $edition = $this->edition(101, 'published', true);
        foreach ([['participant', \App\Services\RegistrationPrivacy::LEGACY_COMBINED_TITLE, 'TEST ONLY combined content'], ['personnel', 'Personnel Privacy Policy', 'TEST ONLY private content']] as [$audience, $title, $content]) {
            DB::table('privacy_policies')->insert(['audience'=>$audience,'version'=>1,'title'=>$title,'content'=>$content,'content_hash'=>hash('sha256',$content),'status'=>'published','created_by'=>$admin,'published_by'=>$admin,'published_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
        }
        self::assertArrayNotHasKey('publicPolicies', $this->page());
        self::assertNull(app(\App\Services\RegistrationPrivacy::class)->resolve($edition,'participant'));
        self::assertSame('TEST ONLY private content', app(\App\Services\PersonnelPrivacy::class)->current()->content);
    }

    public function test_empty_or_draft_only_database_does_not_announce_a_congress(): void
    {
        $this->edition(101,'draft');
        $p = $this->page();
        self::assertNull($p['edition']);
        self::assertArrayNotHasKey('schedule', $p);
        self::assertSame([], $p['competitions']);
        self::assertArrayNotHasKey('publicPolicies', $p);
        foreach ($p['registration'] as $state) self::assertSame('closed',$state['state']);
        $admin=$this->admin();$content='TEST ONLY approved global registration policy.';
        DB::table('privacy_policies')->insert(['audience'=>'participant','version'=>1,'title'=>\App\Services\RegistrationPrivacy::TITLE,'content'=>$content,'content_hash'=>hash('sha256',$content),'status'=>'published','created_by'=>$admin,'published_by'=>$admin,'published_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
        self::assertArrayNotHasKey('publicPolicies', $this->page());
        self::assertStringNotContainsString($content, json_encode($this->page()));
    }

    public function test_latest_archive_is_read_only_and_current_published_edition_takes_priority(): void
    {
        $this->edition(101,'archived',false,['congress_date'=>'2034-01-01','year'=>2034]);
        $archive = $this->edition(102,'archived',false,['congress_date'=>'2034-12-01','year'=>2034]);
        $this->edition(103,'draft');
        $admin = $this->admin();
        $this->settings($archive,$admin,1,'published',['public_individual_enabled'=>true]);
        $p = $this->page();
        self::assertSame(102,$p['edition']['number']);
        self::assertSame('archived',$p['edition']['status']);
        self::assertSame('archived',$p['registration']['individual']['state']);
        $this->edition(104,'published',true);
        $p = $this->page();
        self::assertSame(104,$p['edition']['number']);
        self::assertSame('not_configured',$p['registration']['individual']['state']);
    }

    public function test_public_projection_excludes_drafts_retired_schedule_and_personnel_policies(): void
    {
        $edition = $this->edition(101,'published',true);
        $admin = $this->admin();
        $published = $this->settings($edition,$admin,1,'published');
        $draft = $this->settings($edition,$admin,2,'draft',['public_individual_enabled'=>true]);
        foreach ([[$published,true,'Visible'],[$published,false,'Hidden'],[$draft,true,'Draft']] as [$version,$visible,$title]) {
            DB::table('edition_schedule_items')->insert(['edition_setting_id'=>$version,'title'=>$title,'is_visible'=>$visible,
                'starts_at'=>'2035-01-19 01:00:00+00','created_at'=>now(),'updated_at'=>now()]);
        }
        foreach ([['participant','published','Public policy'],['representative','draft','Draft policy'],['personnel','published','Private policy']] as [$audience,$status,$title]) {
            DB::table('privacy_policies')->insert(['congress_edition_id'=>$edition,'audience'=>$audience,'version'=>1,'title'=>$title,
                'content'=>$title,'content_hash'=>hash('sha256',$title),'status'=>$status,'created_by'=>$admin,
                'published_by'=>$status==='published'?$admin:null,'published_at'=>$status==='published'?now():null,
                'created_at'=>now(),'updated_at'=>now()]);
        }
        foreach ([[true,'published','Public competition'],[false,'published','Inactive competition'],[true,'draft','Draft competition']] as [$active,$status,$title]) {
            $id=DB::table('competitions')->insertGetId(['public_id'=>(string)Str::uuid(),'congress_edition_id'=>$edition,
                'slug'=>Str::slug($title),'is_active'=>$active,'created_at'=>now(),'updated_at'=>now()]);
            DB::table('competition_versions')->insert(['competition_id'=>$id,'congress_edition_id'=>$edition,'version'=>1,
                'title'=>$title,'format'=>'individual','min_members'=>1,'max_members'=>1,'fee_centavos'=>0,'status'=>$status,
                'created_by'=>$admin,'published_by'=>$status==='published'?$admin:null,'published_at'=>$status==='published'?now():null,
                'created_at'=>now(),'updated_at'=>now()]);
        }
        $p = $this->page();
        self::assertSame('closed',$p['registration']['individual']['state']);
        self::assertArrayNotHasKey('schedule',$p);
        $this->assertDatabaseCount('edition_schedule_items',3);
        self::assertSame(['Public competition'],array_column($p['competitions'],'title'));
        self::assertArrayNotHasKey('publicPolicies',$p);
        self::assertFalse($p['competitions'][0]['available']);
        self::assertIsInt($p['competitions'][0]['id']);
        self::assertArrayNotHasKey('created_by',$p['edition']);
    }

    public function test_public_attendee_services_are_accessible_without_personnel_login(): void
    {
        config(['mritcong-access.public_host'=>'','mritcong-access.personnel_host'=>'']);
        $this->get('/track-registration')->assertOk();
        $this->get('/evaluation')->assertOk();
        $this->get('/certificate/verify')->assertOk();
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_configuration_windows_are_reported_without_enabling_forms(): void
    {
        $id=$this->edition(101,'published',true);
        $admin=$this->admin();
        $this->settings($id,$admin,1,'published',[
            'public_individual_enabled'=>true,'individual_opens_at'=>'2035-01-10 01:00:00+00','individual_closes_at'=>'2035-01-10 03:00:00+00',
            'public_bulk_enabled'=>true,'bulk_opens_at'=>'2035-01-11 01:00:00+00',
            'public_competition_enabled'=>true,'competition_closes_at'=>'2035-01-10 02:00:00+00',
        ]);
        $p=$this->page();
        self::assertSame('configured_open',$p['registration']['individual']['state']);
        self::assertSame('scheduled',$p['registration']['bulk']['state']);
        self::assertSame('closed',$p['registration']['competition']['state']);
        $this->travelTo(Carbon::parse('2035-01-22 10:00:00','Asia/Manila'));
        foreach ($this->page()['registration'] as $state) self::assertSame('closed',$state['state']);
    }
}
