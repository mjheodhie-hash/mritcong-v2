<?php

namespace Tests\Integration;

use App\Models\User;
use App\Services\PersonnelManagement;
use App\Services\PersonnelPrivacy;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Carbon;

final class ConfigurationVersioningTest extends IntegrationTestCase
{
    use DatabaseTransactions;

    private const URL = '/admin/congress-editions';
    private const PASSWORD = 'Integration-only!42';
    private User $admin;
    private int $policyId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2035-01-10 10:00:00', 'Asia/Manila'));
        $this->admin = $this->personnel('super_admin');
        $content = 'Temporary integration fixture. Not an operational privacy notice.';
        $this->policyId = DB::table('privacy_policies')->insertGetId([
            'audience' => 'personnel', 'version' => 1, 'title' => 'TEST ONLY',
            'content' => $content, 'content_hash' => hash('sha256', $content),
            'status' => 'published', 'created_by' => $this->admin->id,
            'published_by' => $this->admin->id, 'published_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->acknowledge($this->admin);
    }

    private function personnel(string $type, bool $verified = true, bool $active = true): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'TEST ONLY '.$type, 'email' => $type.'-'.(int) $verified.'-'.(int) $active.'@example.invalid',
            'password' => Hash::make(self::PASSWORD), 'email_verified_at' => $verified ? now() : null,
            'account_type' => $type, 'is_active' => $active, 'session_generation' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return User::query()->findOrFail($id);
    }

    private function acknowledge(User $user): void
    {
        $privacy = app(PersonnelPrivacy::class);
        $policy = $privacy->current();
        self::assertNotNull($policy);
        self::assertSame($this->policyId, (int) $policy->id);
        self::assertTrue($privacy->record($user->id, $privacy->ticket($policy)));
    }

    private function establishCommitteeSession(User $committee): void
    {
        // A different user must not inherit the administrator's password_hash_web.
        $session = $this->app['session']->driver();
        $session->invalidate();
        $session->regenerateToken();
        $this->actingAs($committee, 'web');
        $guard = $this->app['auth']->guard('web');
        $session->put($guard->getName(), $committee->getAuthIdentifier());
        $session->put(PersonnelManagement::SESSION_GENERATION, (int) $committee->session_generation);
        $session->save();
        $this->withCookie($session->getName(), $session->getId())->withCredentials();
    }

    private function fields(int $number = 101, array $changes = []): array
    {
        return array_replace([
            'edition_number' => $number, 'year' => 2035, 'title' => 'TEST ONLY edition '.$number,
            'slug' => 'integration-test-'.$number, 'theme' => 'TEST ONLY theme',
            'host_institution' => 'TEST ONLY institution', 'venue' => 'TEST ONLY venue',
            'congress_date' => '2035-01-20', 'capacity' => 100,
        ], $changes);
    }

    private function createDraft(int $number = 101, array $changes = []): int
    {
        $this->postJson(self::URL, $this->fields($number, $changes))->assertRedirect(self::URL);
        $row = DB::table('congress_editions')->where('edition_number', $number)->first();
        self::assertNotNull($row);
        self::assertSame('draft', $row->status);
        self::assertFalse((bool) $row->is_current);
        return (int) $row->id;
    }

    private function revision(int $id): string
    {
        $response = $this->get(self::URL, ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())]);
        $response->assertOk()->assertJsonPath('component', 'admin/congress-editions');
        $row = collect($response->json('props.editions'))->firstWhere('id', $id);
        self::assertNotNull($row);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $row['revision']);
        return $row['revision'];
    }

    private function confirmation(int $id, array $changes = []): array
    {
        return array_replace(['revision' => $this->revision($id), 'reason' => 'Integration test only', 'confirmed' => true, 'password' => self::PASSWORD], $changes);
    }

    private function auditCount(int $id, string $action): int
    {
        return DB::table('audit_logs')->where('congress_edition_id', $id)->where('action', $action)->where('result', 'success')->count();
    }

    private function page(string $url, string $component): array
    {
        $response = $this->get($url, ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())]);
        $response->assertOk()->assertJsonPath('component', $component);
        $props = $response->json('props');
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $props['revision']);
        return $props;
    }

    private function settings(int $id): array
    {
        return $this->page(self::URL.'/'.$id.'/settings', 'admin/edition-settings');
    }

    private function payment(int $id, string $query = ''): array
    {
        return $this->page(self::URL.'/'.$id.'/payment-methods'.$query, 'admin/edition-payment-methods');
    }

    private function program(int $id, string $query = ''): array
    {
        return $this->page(self::URL.'/'.$id.'/program'.$query, 'admin/edition-program');
    }

    private function saveSettings(int $id, array $overrides = []): void
    {
        $page = $this->settings($id);
        $this->putJson(self::URL.'/'.$id.'/settings', array_replace($page['values'], ['revision' => $page['revision']], $overrides))->assertRedirect(self::URL.'/'.$id.'/settings')->assertSessionHas('workspace_notice.message', 'Congress settings saved as a draft.');
    }

    public function test_automatic_pricing_derives_offers_from_fields(): void
    {
        $this->actingAs($this->admin);
        $id=$this->createDraft();
        $this->saveSettings($id,['automatic_pricing'=>true,'regular_fee'=>'500.00','early_bird_fee'=>'450.00','early_bird_ends_at'=>'2035-01-19T09:00','promo_paid_slots'=>'30','promo_free_slots'=>'1','promo_basis'=>'total_slots','early_bird_enabled'=>false,'bulk_promo_enabled'=>false,'early_bird_bulk_promo_stackable'=>false]);
        $this->assertDatabaseHas('edition_settings',['congress_edition_id'=>$id,'status'=>'draft','early_bird_enabled'=>true,'bulk_promo_enabled'=>true,'early_bird_bulk_promo_stackable'=>true]);
        $page=$this->settings($id);
        $this->putJson(self::URL.'/'.$id.'/settings',array_replace($page['values'],['revision'=>$page['revision'],'automatic_pricing'=>true,'promo_free_slots'=>'']))->assertUnprocessable()->assertJsonValidationErrors('promo_paid_slots');
        $this->saveSettings($id,['automatic_pricing'=>true,'early_bird_fee'=>'','early_bird_starts_at'=>'','early_bird_ends_at'=>'','promo_paid_slots'=>'','promo_free_slots'=>'']);
        $this->assertDatabaseHas('edition_settings',['congress_edition_id'=>$id,'status'=>'draft','early_bird_enabled'=>false,'bulk_promo_enabled'=>false,'early_bird_bulk_promo_stackable'=>false]);
    }

    public function test_compact_registration_derives_fixed_settings_and_keeps_delivery_prerequisites_separate(): void
    {
        $this->actingAs($this->admin);
        $id=$this->createDraft();
        $content='TEST ONLY public rules covering registration, refunds and replacements.';
        DB::table('privacy_policies')->insert(['audience'=>'participant','version'=>1,'title'=>\App\Services\RegistrationPrivacy::TITLE,'content'=>$content,'content_hash'=>hash('sha256',$content),'status'=>'published','created_by'=>$this->admin->id,'published_by'=>$this->admin->id,'published_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
        $this->saveSettings($id,['compact_registration'=>true,'regular_fee'=>'0.00','early_bird_fee'=>'','early_bird_starts_at'=>'2035-01-11T10:00','early_bird_ends_at'=>'','promo_paid_slots'=>'','promo_free_slots'=>'','minimum_bulk_size'=>'12','maximum_bulk_size'=>'3','substitution_closes_at'=>'2035-01-11T11:00','individual_closes_at'=>'2035-01-20T23:59','bulk_closes_at'=>'2035-01-20T23:59']);
        $this->assertDatabaseHas('edition_settings',['congress_edition_id'=>$id,'status'=>'draft','minimum_bulk_size'=>2,'maximum_bulk_size'=>null,'substitution_closes_at'=>null,'early_bird_starts_at'=>null,'promo_basis'=>'total_slots','roster_max_rows'=>500,'supporting_document_max_bytes'=>5242880,'registration_terms'=>$content,'no_refund_policy'=>$content,'substitution_policy'=>$content,'individual_substitution_enabled'=>true,'bulk_substitution_enabled'=>true,'payment_resubmission_enabled'=>true,'certificate_generation_enabled'=>true,'certificate_delivery_enabled'=>true,'approval_email_enabled'=>true]);
        $this->publishSettings($id);
        $this->assertDatabaseHas('congress_editions',['id'=>$id,'status'=>'draft','is_current'=>false]);
        $this->get(self::URL.'/'.$id.'/evaluation',['X-Inertia'=>'true','X-Inertia-Version'=>(string)app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])->assertOk()->assertJsonPath('props.configurationBase',self::URL.'/'.$id.'/evaluation');
        $this->postJson(self::URL.'/'.$id.'/evaluation/publish',['title'=>'TEST ONLY invalid','questions'=>[['prompt'=>'Comment','type'=>'short_text','min_length'=>20,'max_length'=>10]],'expected_version'=>0,'confirmed'=>true])->assertUnprocessable();
        $this->postJson(self::URL.'/'.$id.'/evaluation/publish',['title'=>'TEST ONLY draft evaluation','questions'=>[['prompt'=>'How helpful?','type'=>'scale','scale_labels'=>['Disagree','Neutral','Agree']],['prompt'=>'Comment','type'=>'short_text','required'=>false,'min_length'=>2,'max_length'=>30]],'expected_version'=>0,'confirmed'=>true])->assertRedirect();
        $question=DB::table('evaluation_questions')->join('evaluation_versions','evaluation_versions.id','=','evaluation_questions.evaluation_version_id')->where('evaluation_versions.congress_edition_id',$id)->where('question_type','scale')->select('evaluation_questions.configuration')->sole();
        self::assertSame(3,json_decode($question->configuration,true)['max']);
        $this->get(self::URL.'/'.$id.'/certificates',['X-Inertia'=>'true','X-Inertia-Version'=>(string)app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])->assertOk()->assertJsonPath('props.configurationBase',self::URL.'/'.$id.'/certificates');
    }

    public function test_automatic_settings_allow_documented_staff_actions_after_public_deadlines(): void
    {
        $this->actingAs($this->admin);
        $id=$this->createDraft();
        $content='TEST ONLY public rules for registration and approved replacements.';
        DB::table('privacy_policies')->insert(['audience'=>'participant','version'=>1,'title'=>\App\Services\RegistrationPrivacy::TITLE,'content'=>$content,'content_hash'=>hash('sha256',$content),'status'=>'published','created_by'=>$this->admin->id,'published_by'=>$this->admin->id,'published_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
        $this->saveSettings($id,['compact_registration'=>true,'regular_fee'=>'0.00','early_bird_fee'=>'','early_bird_ends_at'=>'','promo_paid_slots'=>'','promo_free_slots'=>'','individual_closes_at'=>'2035-01-20T09:00','bulk_closes_at'=>'2035-01-20T09:00']);
        $this->publishSettings($id);
        $this->postJson(self::URL.'/'.$id.'/publish',['revision'=>$this->revision($id),'confirmed'=>true])->assertRedirect(self::URL);
        $committee=$this->personnel('committee');$this->acknowledge($committee);
        DB::table('edition_memberships')->insert(['user_id'=>$committee->id,'congress_edition_id'=>$id,'committee_role'=>'registration_committee','is_active'=>true,'assigned_by'=>$this->admin->id,'activated_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
        $this->travelTo(Carbon::parse('2035-01-20 10:00','Asia/Manila'));
        $this->establishCommitteeSession($committee);
        $service=app(\App\Services\IndividualRegistration::class);
        foreach(['individual','bulk'] as $kind){
            self::assertNull($service->configuration(false,$kind));
            $config=$service->configuration(false,$kind,$committee);self::assertNotNull($config);
            self::assertContains('organizer_authorized_addition',$service->internalCategories($config));
        }
        $headers=['X-Inertia'=>'true','X-Inertia-Version'=>(string)app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())];
        $context=$this->get('/manage/registrations',$headers)->assertOk()->json('props.substitution');
        self::assertIsArray($context);self::assertNull($context['cutoff']);self::assertTrue($context['individual']);self::assertTrue($context['bulk']);
        $this->travelTo(Carbon::parse('2035-01-21 00:00','Asia/Manila'));
        $this->establishCommitteeSession($committee);
        self::assertNull($service->configuration(false,'individual',$committee));
        $this->get('/manage/registrations',$headers)->assertOk()->assertJsonPath('props.substitution',null);
    }

    public function test_published_artwork_preview_is_private_and_checks_integrity(): void
    {
        Storage::fake('local');
        $this->actingAs($this->admin);
        $id=$this->createDraft();
        $url=self::URL.'/'.$id.'/certificates';
        $this->get($url.'/artwork')->assertNotFound();
        $this->post($url.'/publish',['title'=>'TEST ONLY artwork','artwork'=>UploadedFile::fake()->image('artwork.jpg',1600,900),'expected_version'=>0,'confirmed'=>true])->assertRedirect();
        $t=DB::table('certificate_templates')->where('congress_edition_id',$id)->where('status','published')->sole();
        $response=$this->get($url.'/artwork')->assertOk()->assertHeader('Content-Type','image/jpeg');
        self::assertStringContainsString('no-store',$response->headers->get('Cache-Control'));
        self::assertSame($t->artwork_sha256,hash('sha256',$response->getContent()));
        Storage::disk('local')->put($t->artwork_path,'TEST ONLY corrupted artwork');
        $this->get($url.'/artwork')->assertStatus(409);
        $committee=$this->personnel('committee');$this->acknowledge($committee);$this->establishCommitteeSession($committee);
        $this->getJson($url.'/artwork')->assertForbidden();
    }

    private function publishSettings(int $id): void
    {
        $this->postJson(self::URL.'/'.$id.'/settings/publish', ['revision'=>$this->settings($id)['revision'],'confirmed'=>true])->assertRedirect(self::URL.'/'.$id.'/settings')->assertSessionHas('workspace_notice.message', 'Congress settings published.');
    }

    private function confirm(array $page): array
    {
        return ['revision' => $page['revision'], 'reason' => 'TEST ONLY', 'password' => self::PASSWORD, 'confirmed' => true];
    }

    private function draftId(int $id): int
    {
        $row = DB::table('edition_settings')->where('congress_edition_id', $id)->where('status', 'draft')->sole();
        return (int) $row->id;
    }

    private function methodData(int $id, array $overrides = []): array
    {
        return array_replace($this->confirm($this->payment($id)), ['method_type' => 'bank_transfer', 'provider_name' => 'TEST ONLY bank', 'account_name' => 'TEST ONLY recipient', 'account_number' => 'TEST-IDENTIFIER', 'instructions' => 'TEST ONLY instructions', 'is_active' => true, 'sort_order' => 0, 'remove_qr' => false], $overrides);
    }

    private function scheduleData(int $id, array $overrides = []): array
    {
        return array_replace(['revision' => $this->program($id)['revision'], 'title' => 'TEST ONLY session', 'starts_at' => '2035-01-20T09:00', 'ends_at' => '2035-01-20T10:00', 'sort_order' => 0, 'is_visible' => true], $overrides);
    }

    private function institution(bool $active): int
    {
        return DB::table('institutions')->insertGetId(['name' => 'TEST ONLY institution '.(int) $active, 'is_active' => $active, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function assign(int $id, array $ids): void
    {
        $this->putJson(self::URL.'/'.$id.'/program/institutions', ['revision' => $this->program($id)['revision'], 'eligible_ids' => $ids])->assertRedirect(self::URL.'/'.$id.'/program');
    }

    public function test_settings_draft_validation_revision_and_publication(): void
    {
        $this->actingAs($this->admin);
        $id = $this->createDraft();
        $url = self::URL.'/'.$id.'/settings';
        $initial = $this->settings($id);
        $data = array_replace($initial['values'], ['revision' => $initial['revision'], 'reason' => 'TEST ONLY', 'regular_fee' => '123.45', 'individual_opens_at' => '2035-01-20T09:00', 'individual_closes_at' => '2035-01-20T10:00']);
        $this->putJson($url, array_replace($data, ['regular_fee' => '12.345', 'maximum_bulk_size' => '1']))->assertUnprocessable()->assertJsonValidationErrors(['regular_fee', 'maximum_bulk_size']);
        $this->assertDatabaseCount('edition_settings', 0);
        $this->putJson($url, $data)->assertRedirect($url);
        $draft = $this->draftId($id);
        $this->assertDatabaseHas('edition_settings', ['id' => $draft, 'version' => 1, 'regular_fee_centavos' => 12345]);
        self::assertSame('UTC', DB::selectOne("SELECT current_setting('TimeZone') AS timezone")->timezone);
        $period = DB::table('edition_settings')->where('id', $draft)->sole();
        self::assertSame('2035-01-20 01:00', Carbon::parse($period->individual_opens_at)->utc()->format('Y-m-d H:i'));
        self::assertSame('2035-01-20 02:00', Carbon::parse($period->individual_closes_at)->utc()->format('Y-m-d H:i'));
        self::assertSame('2035-01-20T09:00', $this->settings($id)['values']['individual_opens_at']);
        $this->putJson($url, array_replace($data, ['regular_fee' => '999.00']))->assertUnprocessable()->assertJsonValidationErrors('revision');
        $this->saveSettings($id, ['public_individual_enabled' => true]);
        $this->postJson($url.'/publish', $this->confirm($this->settings($id)))->assertUnprocessable()->assertJsonValidationErrors('confirmed');
        $this->saveSettings($id, ['public_individual_enabled' => false]);
        $this->postJson($url.'/publish', ['revision'=>$this->settings($id)['revision'],'confirmed'=>false])->assertUnprocessable()->assertJsonValidationErrors('confirmed');
        $this->publishSettings($id);
        $this->assertDatabaseHas('edition_settings', ['id' => $draft, 'status' => 'published', 'regular_fee_centavos' => 12345]);
        self::assertSame(1, $this->auditCount($id, 'edition.settings_published'));
    }

    public function test_registration_questions_are_validated_and_versioned(): void
    {
        $this->actingAs($this->admin);
        $id=$this->createDraft();$url=self::URL.'/'.$id.'/settings';
        $q=['label'=>'TEST ONLY discovery','scope'=>'individual','type'=>'dropdown','required'=>true,'placeholder'=>'','options'=>['School','Online']];
        $page=$this->settings($id);
        $this->putJson($url,array_replace($page['values'],['revision'=>$page['revision'],'participant_fields'=>[array_replace($q,['options'=>['School','School']])]]))->assertUnprocessable()->assertJsonValidationErrors('additional_answers');
        $this->saveSettings($id,['participant_fields'=>[$q]]);$this->publishSettings($id);
        $published=DB::table('edition_settings')->where('congress_edition_id',$id)->where('status','published')->sole();
        self::assertSame('TEST ONLY discovery',json_decode($published->participant_fields,true)[0]['label']);
        $this->saveSettings($id,['participant_fields'=>[]]);
        self::assertSame([], $this->settings($id)['values']['participant_fields']);
        self::assertSame('TEST ONLY discovery',json_decode(DB::table('edition_settings')->where('id',$published->id)->value('participant_fields'),true)[0]['label']);
    }

    public function test_payment_validation_stale_revision_and_redacted_audit(): void
    {
        $this->actingAs($this->admin);
        $id = $this->createDraft();
        $this->saveSettings($id);
        $url = self::URL.'/'.$id.'/payment-methods';
        $data = $this->methodData($id);
        $this->postJson($url, array_replace($data, ['account_number' => null]))->assertUnprocessable()->assertJsonValidationErrors('account_number');
        $this->postJson($url, array_replace($data, ['confirmed' => false]))->assertUnprocessable()->assertJsonValidationErrors('confirmed');
        $this->assertDatabaseCount('edition_payment_methods', 0);
        $withoutExtras=array_diff_key($data,array_flip(['reason','password','instructions','sort_order','is_active']));
        $this->postJson($url, $withoutExtras)->assertRedirect($url);
        $method = DB::table('edition_payment_methods')->sole();
        self::assertNull($method->instructions);
        self::assertTrue(\App\Services\PaymentMethods::available($this->draftId($id))->contains('id',$method->id));
        $this->postJson($url, $data)->assertUnprocessable()->assertJsonValidationErrors('revision');
        $this->postJson($url.'/'.$method->id, $this->methodData($id, ['is_active' => false]))->assertRedirect($url);
        $this->assertDatabaseHas('edition_payment_methods', ['id' => $method->id, 'is_active' => true]);
        self::assertSame(1, $this->auditCount($id, 'edition.payment_method_created'));
        self::assertSame(1, $this->auditCount($id, 'edition.payment_method_updated'));
        foreach (DB::table('audit_logs')->whereIn('action', ['edition.payment_method_created', 'edition.payment_method_updated'])->get() as $audit) {
            self::assertStringNotContainsString('TEST-IDENTIFIER', $audit->before_values.$audit->after_values);
            self::assertStringNotContainsString('TEST ONLY recipient', $audit->before_values.$audit->after_values);
            self::assertStringNotContainsString('TEST ONLY instructions', $audit->before_values.$audit->after_values);
        }
    }

    public function test_remove_payment_method_preserves_published_history(): void
    {
        $this->actingAs($this->admin);
        $id=$this->createDraft(); $this->saveSettings($id);
        $url=self::URL.'/'.$id.'/payment-methods';
        $this->postJson($url,$this->methodData($id))->assertRedirect($url);
        $this->postJson($url,$this->methodData($id,['method_type'=>'e_wallet','provider_name'=>'GCash']))->assertRedirect($url);
        $old=$this->draftId($id); $this->publishSettings($id);
        $this->saveSettings($id); $draft=$this->draftId($id);
        $method=DB::table('edition_payment_methods')->where('edition_setting_id',$draft)->where('provider_name','TEST ONLY bank')->sole();
        $remaining=DB::table('edition_payment_methods')->where('edition_setting_id',$draft)->where('provider_name','GCash')->sole();
        $revision=$this->payment($id)['revision'];
        $this->deleteJson($url.'/'.$method->id,['revision'=>$revision,'confirmed'=>false])->assertUnprocessable()->assertJsonValidationErrors('confirmed');
        $this->deleteJson($url.'/'.$method->id,['revision'=>$revision,'confirmed'=>true])->assertRedirect($url);
        $this->assertDatabaseHas('edition_payment_methods',['id'=>$method->id,'is_active'=>false]);
        self::assertCount(2,\App\Services\PaymentMethods::available($old));
        self::assertCount(1,\App\Services\PaymentMethods::available($draft));
        self::assertCount(1,$this->payment($id)['methods']);
        $this->deleteJson($url.'/'.$method->id,['revision'=>$revision,'confirmed'=>true])->assertUnprocessable()->assertJsonValidationErrors('revision');
        $this->postJson($url.'/'.$method->id,$this->methodData($id))->assertNotFound();
        $this->postJson($url.'/reorder',['revision'=>$this->payment($id)['revision'],'ids'=>[(int)$remaining->id],'confirmed'=>true])->assertRedirect($url);
        self::assertSame(1,$this->auditCount($id,'edition.payment_method_removed'));
        $this->assertDatabaseCount('edition_payment_methods',4);
    }

    public function test_payment_order_rcbc_qr_and_audit_view(): void
    {
        Storage::fake('local');
        $this->actingAs($this->admin);
        $id=$this->createDraft(); $this->saveSettings($id);
        $url=self::URL.'/'.$id.'/payment-methods';
        $data=array_diff_key($this->methodData($id,['provider_name'=>'RCBC']),array_flip(['reason','password','instructions','sort_order']));
        $data['qr']=UploadedFile::fake()->image('rcbc.png',128,128);
        $this->post($url,$data,['Accept'=>'application/json'])->assertRedirect($url);
        $rcbc=DB::table('edition_payment_methods')->sole();
        self::assertTrue(\App\Services\IndividualRegistration::hasPaymentQr($rcbc));
        $this->get($url.'/'.$rcbc->id.'/qr')->assertOk()->assertHeader('Content-Type','image/png');
        $this->postJson($url,$this->methodData($id,['provider_name'=>'GCash','method_type'=>'e_wallet']))->assertRedirect($url);
        $ids=DB::table('edition_payment_methods')->where('edition_setting_id',$this->draftId($id))->orderBy('sort_order')->pluck('id')->map(fn($id)=>(int)$id)->all();
        $revision=$this->payment($id)['revision']; $reverse=array_reverse($ids);
        $this->postJson($url.'/reorder',['revision'=>$revision,'ids'=>[$ids[0]],'confirmed'=>true])->assertUnprocessable()->assertJsonValidationErrors('ids');
        $this->postJson($url.'/reorder',['revision'=>$revision,'ids'=>$reverse,'confirmed'=>false])->assertUnprocessable()->assertJsonValidationErrors('confirmed');
        $this->postJson($url.'/reorder',['revision'=>$revision,'ids'=>$reverse,'confirmed'=>true])->assertRedirect($url);
        self::assertSame($reverse,DB::table('edition_payment_methods')->where('edition_setting_id',$this->draftId($id))->orderBy('sort_order')->pluck('id')->map(fn($id)=>(int)$id)->all());
        $this->postJson($url.'/reorder',['revision'=>$revision,'ids'=>$ids,'confirmed'=>true])->assertUnprocessable()->assertJsonValidationErrors('revision');
        self::assertSame(1,$this->auditCount($id,'edition.payment_methods_reordered'));
        $response=$this->get('/admin/audit-logs?module=editions&edition='.$id,['X-Inertia'=>'true','X-Inertia-Version'=>(string)app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())]);
        $response->assertOk()->assertJsonPath('component','admin/audit-logs');
        self::assertTrue(collect($response->json('props.rows.data'))->contains('action','edition.payment_methods_reordered'));
        self::assertStringNotContainsString('TEST-IDENTIFIER',$response->getContent());
        $committee=$this->personnel('committee');$this->acknowledge($committee);$this->establishCommitteeSession($committee);
        $this->getJson('/admin/audit-logs')->assertForbidden();
        Storage::disk('local')->deleteDirectory('payment-qr');
    }

    public function test_private_qr_validation_retrieval_and_immutable_replacement(): void
    {
        self::assertTrue(extension_loaded('gd'), 'Enable GD in the testing PHP installation before executing this suite.');
        Storage::fake('local');
        try {
            $this->actingAs($this->admin);
            $id = $this->createDraft();
            $this->saveSettings($id);
            $url = self::URL.'/'.$id.'/payment-methods';
            $headers = ['Accept' => 'application/json'];
            $this->post($url, $this->methodData($id, ['method_type'=>'e_wallet','provider_name'=>'GCash','qr' => UploadedFile::fake()->createWithContent('invalid.png', 'not an image')]), $headers)->assertUnprocessable()->assertJsonValidationErrors('qr');
            $this->post($url, $this->methodData($id, ['method_type'=>'e_wallet','provider_name'=>'GCash','qr' => UploadedFile::fake()->image('small.png', 32, 32)]), $headers)->assertUnprocessable()->assertJsonValidationErrors('qr');
            $this->assertDatabaseCount('edition_payment_methods', 0);
            $this->post($url, $this->methodData($id, ['qr' => UploadedFile::fake()->image('fixture.png', 128, 128)]), $headers)->assertUnprocessable()->assertJsonValidationErrors('qr');
            $this->post($url, $this->methodData($id, ['method_type'=>'e_wallet','provider_name'=>'GCash','qr' => UploadedFile::fake()->image('fixture.png', 128, 128)]), $headers)->assertRedirect($url);
            $method = DB::table('edition_payment_methods')->sole();
            $path = $method->payment_qr_path;
            self::assertMatchesRegularExpression('/^payment-qr\/[a-f0-9-]{36}\.png$/', $path);
            Storage::disk('local')->assertExists($path);
            self::assertSame(IMAGETYPE_PNG, getimagesizefromstring(Storage::disk('local')->get($path))[2]);
            $qr = $url.'/'.$method->id.'/qr';
            $response = $this->get($qr)->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
            self::assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            $other = $this->createDraft(102);
            $this->get(self::URL.'/'.$other.'/payment-methods/'.$method->id.'/qr')->assertNotFound();
            $this->post($url.'/'.$method->id, $this->methodData($id, ['method_type'=>'e_wallet','provider_name'=>'GCash','qr' => UploadedFile::fake()->image('replacement.jpg', 128, 128)]), $headers)->assertRedirect($url);
            $new = DB::table('edition_payment_methods')->where('id', $method->id)->value('payment_qr_path');
            self::assertNotSame($path, $new);
            Storage::disk('local')->assertExists([$path, $new]);
            $committee = $this->personnel('committee');
            $this->acknowledge($committee);
            $this->establishCommitteeSession($committee);
            $this->getJson($qr)->assertForbidden();
            $this->assertAuthenticatedAs($committee, 'web');
        } finally {
            Storage::disk('local')->deleteDirectory('payment-qr');
        }
    }

    public function test_institution_selection_rejects_invalid_inactive_and_stale_requests(): void
    {
        $this->actingAs($this->admin);
        $id = $this->createDraft();
        $this->saveSettings($id);
        $active = $this->institution(true);
        $inactive = $this->institution(false);
        DB::table('institutions')->where('id', $active)->update(['city_municipality'=>'TEST ONLY Calapan City','province'=>'TEST ONLY province','directory_request_address'=>'TEST ONLY school address']);
        $directory = collect($this->program($id)['institutions'])->keyBy('id');
        self::assertSame('TEST ONLY Calapan City', $directory[$active]['city_municipality']);
        self::assertSame('TEST ONLY school address', $directory[$active]['address']);
        self::assertArrayNotHasKey('province', $directory[$active]);
        self::assertNull($directory[$inactive]['address']);
        $url = self::URL.'/'.$id.'/program/institutions';
        $data = ['revision' => $this->program($id)['revision'], 'eligible_ids' => [$active]];
        $this->putJson($url, array_replace($data, ['eligible_ids' => [$inactive]]))->assertUnprocessable()->assertJsonValidationErrors('eligible_ids');
        $this->putJson($url, array_replace($data, ['eligible_ids' => [999999999]]))->assertUnprocessable()->assertJsonValidationErrors('eligible_ids');
        $this->assertDatabaseCount('edition_institutions', 0);
        $this->putJson($url, $data)->assertRedirect(self::URL.'/'.$id.'/program');
        $this->putJson($url, array_replace($data, ['eligible_ids' => []]))->assertUnprocessable()->assertJsonValidationErrors('revision');
        $this->assign($id, []);
        $this->assertDatabaseHas('edition_institutions', ['edition_setting_id' => $this->draftId($id), 'institution_id' => $active, 'is_eligible' => false]);
        $this->assertDatabaseCount('institutions', 2);
        self::assertSame(2, $this->auditCount($id, 'edition.institutions_updated'));
    }

    public function test_retired_schedule_routes_do_not_modify_legacy_records_or_block_draft_date(): void
    {
        $this->actingAs($this->admin);
        $id = $this->createDraft();
        $this->saveSettings($id);
        $url = self::URL.'/'.$id.'/program/schedule';
        $item = DB::table('edition_schedule_items')->insertGetId(['edition_setting_id'=>$this->draftId($id),'title'=>'TEST ONLY legacy','is_visible'=>true,'starts_at'=>'2035-01-19 01:00:00+00','created_at'=>now(),'updated_at'=>now()]);
        $data = $this->scheduleData($id);
        $this->postJson($url, $data)->assertStatus(410);
        $this->patchJson($url.'/'.$item, $data)->assertStatus(410);
        $this->deleteJson($url.'/'.$item, ['revision'=>$data['revision'],'confirmed'=>true])->assertStatus(410);
        self::assertArrayNotHasKey('schedule', $this->program($id, '?section=schedule'));
        $this->patchJson(self::URL.'/'.$id, [...$this->fields(101, ['congress_date' => '2035-01-18']), 'revision' => $this->revision($id)])->assertRedirect(self::URL);
        $this->assertDatabaseHas('edition_schedule_items',['id'=>$item,'title'=>'TEST ONLY legacy','is_visible'=>true]);
        $this->assertDatabaseCount('edition_schedule_items',1);
        self::assertSame(0, $this->auditCount($id, 'edition.schedule_removed'));
    }

    public function test_new_settings_version_copies_children_and_preserves_published_history(): void
    {
        $this->actingAs($this->admin);
        $id = $this->createDraft();
        $this->saveSettings($id, ['regular_fee' => '100.00']);
        $v1 = $this->draftId($id);
        $paymentUrl = self::URL.'/'.$id.'/payment-methods';
        $programUrl = self::URL.'/'.$id.'/program';
        $stale = $this->confirm($this->settings($id));
        $this->postJson($paymentUrl, $this->methodData($id))->assertRedirect($paymentUrl);
        $this->postJson(self::URL.'/'.$id.'/settings/publish', $stale)->assertUnprocessable()->assertJsonValidationErrors('revision');
        $inst = $this->institution(true);
        $this->assign($id, [$inst]);
        DB::table('edition_schedule_items')->insert(['edition_setting_id'=>$v1,'title'=>'TEST ONLY session','is_visible'=>true,'starts_at'=>'2035-01-20 01:00:00+00','created_at'=>now(),'updated_at'=>now()]);
        $this->publishSettings($id);
        self::assertFalse($this->payment($id)['editable']);
        self::assertFalse($this->program($id)['editable']);
        $this->saveSettings($id, ['regular_fee' => '200.00']);
        $v2 = $this->draftId($id);
        self::assertNotSame($v1, $v2);
        foreach (['edition_payment_methods', 'edition_institutions'] as $table) {
            $old = (array) DB::table($table)->where('edition_setting_id', $v1)->sole();
            $new = (array) DB::table($table)->where('edition_setting_id', $v2)->sole();
            self::assertNotSame($old['id'], $new['id']);
            foreach (['id', 'edition_setting_id', 'created_at', 'updated_at'] as $key) { unset($old[$key], $new[$key]); }
            self::assertSame($old, $new);
        }
        $oldMethod = DB::table('edition_payment_methods')->where('edition_setting_id', $v1)->sole();
        $newMethod = DB::table('edition_payment_methods')->where('edition_setting_id', $v2)->sole();
        $this->postJson($paymentUrl.'/'.$oldMethod->id, $this->methodData($id))->assertNotFound();
        $this->postJson($paymentUrl.'/'.$newMethod->id, $this->methodData($id, ['provider_name' => 'TEST ONLY new provider']))->assertRedirect($paymentUrl);
        $this->assign($id, []);
        $this->assertDatabaseMissing('edition_schedule_items', ['edition_setting_id' => $v2]);
        // Retired schedule requests no longer count toward this workflow. Explicitly verify the existing shared publication throttle.
        $this->postJson(self::URL.'/'.$id.'/settings/publish', $this->confirm($this->settings($id)))->assertStatus(429);
        $this->assertDatabaseHas('edition_settings', ['id' => $v2, 'status' => 'draft']);
        $this->travel(61)->seconds();
        $this->publishSettings($id);
        $this->assertDatabaseHas('edition_settings', ['id' => $v1, 'status' => 'retired', 'regular_fee_centavos' => 10000]);
        $this->assertDatabaseHas('edition_settings', ['id' => $v2, 'status' => 'published', 'regular_fee_centavos' => 20000]);
        $this->assertDatabaseHas('edition_payment_methods', ['id' => $oldMethod->id, 'provider_name' => 'TEST ONLY bank']);
        $this->assertDatabaseHas('edition_institutions', ['edition_setting_id' => $v1, 'institution_id' => $inst, 'is_eligible' => true]);
        $this->assertDatabaseHas('edition_schedule_items', ['edition_setting_id' => $v1, 'title' => 'TEST ONLY session']);
        $this->assertDatabaseMissing('edition_schedule_items', ['edition_setting_id' => $v2]);
        self::assertSame('retired', $this->program($id, '?version=1')['selectedStatus']);
        self::assertFalse($this->payment($id, '?version=1')['editable']);
        self::assertSame(1, $this->auditCount($id, 'edition.settings_retired'));
    }

    public function test_guest_committee_and_archived_edition_cannot_modify_configuration(): void
    {
        $this->actingAs($this->admin);
        $id = $this->createDraft();
        $this->saveSettings($id);
        $url = self::URL.'/'.$id;
        $settings = array_replace($this->settings($id)['values'], ['revision' => $this->settings($id)['revision'], 'reason' => 'TEST ONLY']);
        $payment = $this->methodData($id);
        $schedule = $this->scheduleData($id);
        $this->postJson($url.'/publish', $this->confirmation($id))->assertRedirect(self::URL);
        $this->travelTo(Carbon::parse('2035-01-22 10:00:00', 'Asia/Manila'));
        $this->postJson($url.'/archive', $this->confirmation($id))->assertRedirect(self::URL);
        $this->putJson($url.'/settings', $settings)->assertForbidden();
        $this->postJson($url.'/payment-methods', $payment)->assertForbidden();
        $this->postJson($url.'/program/schedule', $schedule)->assertStatus(410);
        self::assertFalse($this->program($id)['editable']);
        $committee = $this->personnel('committee');
        $this->acknowledge($committee);
        $this->establishCommitteeSession($committee);
        foreach (['settings', 'program', 'payment-methods'] as $page) $this->getJson($url.'/'.$page)->assertForbidden();
        $this->putJson($url.'/settings', $settings)->assertForbidden();
        $this->postJson($url.'/payment-methods', $payment)->assertForbidden();
        $this->postJson($url.'/program/schedule', $schedule)->assertForbidden();
        $this->assertAuthenticatedAs($committee, 'web');
        $this->app['auth']->guard('web')->logout();
        $session = $this->app['session']->driver();
        $session->invalidate();
        $session->save();
        $this->withCookie($session->getName(), $session->getId());
        $this->postJson($url.'/program/schedule', $schedule)->assertUnauthorized();
        $this->assertDatabaseCount('edition_payment_methods', 0);
        $this->assertDatabaseCount('edition_schedule_items', 0);
    }
    public function test_supported_individual_and_attendance_settings_can_publish_but_unfinished_modules_cannot(): void
    {
        $this->actingAs($this->admin);
        $id=$this->createDraft();
        $this->saveSettings($id,['public_individual_enabled'=>true,'regular_fee'=>'500.00','registration_terms'=>'TEST ONLY terms','no_refund_policy'=>'TEST ONLY refund',
            'individual_opens_at'=>'2035-01-20T09:00','individual_closes_at'=>'2035-01-20T10:00',
            'public_competition_enabled'=>true]);
        $this->postJson(self::URL.'/'.$id.'/settings/publish',$this->confirm($this->settings($id)))->assertUnprocessable()->assertJsonValidationErrors('confirmed');
        $this->saveSettings($id,['public_competition_enabled'=>false,'public_bulk_enabled'=>true,'bulk_opens_at'=>'2035-01-20T09:00','bulk_closes_at'=>'2035-01-20T10:00']);
        $this->saveSettings($id,['bulk_substitution_enabled'=>true,'individual_substitution_enabled'=>true,'payment_resubmission_enabled'=>true]);
        $this->postJson(self::URL.'/'.$id.'/settings/publish',$this->confirm($this->settings($id)))->assertUnprocessable()->assertJsonValidationErrors('confirmed');
        $this->saveSettings($id,['substitution_closes_at'=>'2035-01-20T09:30','substitution_policy'=>'TEST ONLY replacements','internal_participant_enabled'=>true,'walk_in_enabled'=>true]);
        $this->publishSettings($id);
        $this->assertDatabaseHas('edition_settings',['congress_edition_id'=>$id,'status'=>'published','public_individual_enabled'=>true,'public_bulk_enabled'=>true,'bulk_substitution_enabled'=>true,'individual_substitution_enabled'=>true,'payment_resubmission_enabled'=>true,'internal_participant_enabled'=>true,'walk_in_enabled'=>false]);
    }

    public function test_deadline_based_settings_remove_registration_switches(): void
    {
        $this->actingAs($this->admin);
        $id=$this->createDraft();
        $this->saveSettings($id,['automatic_registration'=>true,'regular_fee'=>'0.00','registration_terms'=>'TEST ONLY terms','no_refund_policy'=>'TEST ONLY refund',
            'individual_closes_at'=>'2035-01-20T09:00','bulk_closes_at'=>'2035-01-20T10:00','walk_in_enabled'=>true]);
        $draft=DB::table('edition_settings')->where('congress_edition_id',$id)->where('status','draft')->sole();
        self::assertTrue((bool)$draft->automatic_registration);
        self::assertNull($draft->individual_opens_at);
        self::assertNull($draft->bulk_opens_at);
        self::assertNull($draft->competition_closes_at);
        self::assertFalse((bool)$draft->walk_in_enabled);
        $this->publishSettings($id);
        $this->assertDatabaseHas('edition_settings',['id'=>$draft->id,'status'=>'published','automatic_registration'=>true,'public_individual_enabled'=>true,'public_bulk_enabled'=>true,'public_competition_enabled'=>true,'internal_participant_enabled'=>true,'internal_competition_enabled'=>true]);
        $this->postJson(self::URL.'/'.$id.'/publish',['revision'=>$this->revision($id),'confirmed'=>true])->assertRedirect(self::URL);
        $content='TEST ONLY registration privacy';
        DB::table('privacy_policies')->insert(['audience'=>'participant','title'=>\App\Services\RegistrationPrivacy::TITLE,'version'=>1,'content'=>$content,'content_hash'=>hash('sha256',$content),'status'=>'published','created_by'=>$this->admin->id,'published_by'=>$this->admin->id,'published_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
        $service=app(\App\Services\IndividualRegistration::class);
        self::assertNotNull($service->configuration(false,'individual'));
        self::assertNotNull($service->configuration(false,'bulk'));
        $competition=['format'=>'individual','min_members'=>1,'max_members'=>1,'opens'=>'2035-01-19T09:00','mechanics'=>'TEST ONLY mechanics','terms'=>'TEST ONLY terms','refund'=>'TEST ONLY refund','expected_version'=>0,'free_confirmed'=>true,'confirmed'=>true];
        $this->postJson('/manage/competitions/publish',$competition+['title'=>'TEST ONLY Alpha','closes'=>'2035-01-20T09:00'])->assertRedirect('/manage/competitions');
        $this->postJson('/manage/competitions/publish',$competition+['title'=>'TEST ONLY Beta','closes'=>'2035-01-20T10:00','unified_rules'=>true])->assertRedirect('/manage/competitions');
        $this->get('/register/competition')->assertOk()->assertViewHas('config',fn($config)=>$config['versions']->isEmpty())->assertSee('closed or unavailable');
        $this->travelTo(Carbon::parse('2035-01-19 09:00','Asia/Manila'));
        $this->get('/register/competition')->assertOk()->assertViewHas('config',fn($config)=>$config['versions']->count()===2)->assertSee('Registration terms')->assertSee('aria-label="I agree to the Terms and Privacy Notice"',false);
        $eventIds=DB::table('competition_versions')->where('congress_edition_id',$id)->where('status','published')->pluck('id','title');
        $this->get('/register/competition?event='.$eventIds['TEST ONLY Alpha'])->assertOk()->assertViewHas('config',fn($config)=>$config['versions']->pluck('title')->all()===['TEST ONLY Alpha'])->assertDontSee('TEST ONLY Beta');
        $this->get('/register/competition?event=999999999')->assertOk()->assertSee('closed or unavailable');
        $this->travelTo(Carbon::parse('2035-01-20 09:00','Asia/Manila'));
        self::assertNull($service->configuration(false,'individual'));
        self::assertNotNull($service->configuration(false,'bulk'));
        $this->get('/register/competition')->assertOk()->assertViewHas('config',fn($config)=>$config['versions']->pluck('title')->all()===['TEST ONLY Beta'])->assertDontSee('Registration terms')->assertSee('aria-label="I agree to the Terms and Privacy Notice"',false);
        $this->get('/register/competition?event='.$eventIds['TEST ONLY Alpha'])->assertOk()->assertSee('closed or unavailable');
        $this->travelTo(Carbon::parse('2035-01-20 10:00','Asia/Manila'));
        self::assertNull($service->configuration(false,'bulk'));
        $this->get('/register/competition')->assertOk()->assertViewHas('config',fn($config)=>$config['versions']->isEmpty())->assertSee('closed or unavailable');
    }

    public function test_attendance_requires_no_configurable_window(): void
    {
        $this->actingAs($this->admin);
        $id = $this->createDraft();
        $page = $this->settings($id);
        foreach (['attendance_enabled','attendance_opens_at','attendance_closes_at'] as $field) self::assertArrayNotHasKey($field,$page['values']);
        $this->putJson(self::URL.'/'.$id.'/settings',array_replace($page['values'],['revision'=>$page['revision'],'attendance_opens_at'=>'2035-01-19T09:00','attendance_closes_at'=>'2035-01-21T00:00','attendance_enabled'=>true]))->assertUnprocessable()->assertJsonValidationErrors(['attendance_enabled','attendance_opens_at','attendance_closes_at']);
        $this->saveSettings($id);
        $this->publishSettings($id);
        $this->patchJson(self::URL.'/'.$id,[...$this->fields(101,['congress_date'=>'2035-01-21']),'revision'=>$this->revision($id)])->assertRedirect(self::URL);
        $this->assertDatabaseHas('congress_editions',['id'=>$id,'congress_date'=>'2035-01-21']);
    }

    public function test_draft_edition_competition_and_appearance_are_independent(): void
    {
        $this->actingAs($this->admin);
        $a=$this->createDraft(101);$b=$this->createDraft(102);
        $url=self::URL.'/'.$a.'/appearance';
        $payload=['kind'=>'branding','scope'=>'edition','edition_id'=>$a,'base_version'=>0,'colors'=>\App\Services\SystemCustomization::COLORS];
        $this->postJson($url,array_replace($payload,['edition_id'=>$b]))->assertUnprocessable();
        $this->postJson($url,$payload)->assertRedirect($url);
        $this->assertDatabaseHas('branding_versions',['congress_edition_id'=>$a,'status'=>'published','version'=>1]);
        $this->assertDatabaseMissing('branding_versions',['congress_edition_id'=>$b]);
        $this->postJson($url,$payload)->assertUnprocessable();
        $template=['kind'=>'competition_approved','scope'=>'edition','edition_id'=>$a,'base_version'=>0,'subject'=>'TEST ONLY competition','body'=>'TEST ONLY notice'];
        $this->postJson($url,$template)->assertRedirect($url);
        $this->assertDatabaseHas('email_template_versions',['congress_edition_id'=>$a,'template_key'=>'competition_approved','version'=>1]);
        $this->assertDatabaseMissing('email_template_versions',['congress_edition_id'=>$b]);
        $comp=self::URL.'/'.$a.'/competitions';
        $entry=['title'=>'TEST ONLY contest','format'=>'individual','min_members'=>1,'max_members'=>1,'opens'=>'2035-01-10T10:00','closes'=>'2035-01-19T17:00','mechanics'=>'TEST ONLY rules','terms'=>'TEST ONLY terms','refund'=>'TEST ONLY refund','expected_version'=>0,'free_confirmed'=>true,'confirmed'=>true];
        $this->postJson($comp.'/publish',$entry)->assertRedirect($comp);
        $this->assertDatabaseHas('competition_versions',['congress_edition_id'=>$a,'status'=>'published','version'=>1]);
        $this->assertDatabaseMissing('competition_versions',['congress_edition_id'=>$b]);
        $this->assertDatabaseHas('congress_editions',['id'=>$a,'status'=>'draft','is_current'=>false]);
        $v=DB::table('competition_versions')->where('congress_edition_id',$a)->sole();
        $revision=array_replace($entry,['competition_id'=>$v->competition_id,'expected_version'=>1]);
        $this->postJson(self::URL.'/'.$b.'/competitions/publish',$revision)->assertNotFound();
        // Six shared publication attempts have been used, including invalid requests.
        $this->postJson($comp.'/publish',$revision)->assertStatus(429);
        $this->assertDatabaseHas('competition_versions',['id'=>$v->id,'status'=>'published','version'=>1]);
        $this->assertDatabaseMissing('competition_versions',['congress_edition_id'=>$a,'version'=>2]);
        $this->travel(61)->seconds();
        $this->postJson($comp.'/publish',$revision)->assertRedirect($comp);
        $this->assertDatabaseHas('competition_versions',['id'=>$v->id,'status'=>'retired']);
        $this->assertDatabaseHas('competition_versions',['congress_edition_id'=>$a,'version'=>2,'status'=>'published']);
        $this->assertNull(app(\App\Services\SystemCustomization::class)->currentEdition());
    }

    public function test_appearance_preview_uses_the_public_homepage_projection(): void
    {
        $this->actingAs($this->admin);
        $id=$this->createDraft(101);
        $this->get('/admin/congress-editions/'.$id.'/appearance',[
            'X-Inertia'=>'true',
            'X-Inertia-Version'=>(string)app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request()),
        ])->assertOk()->assertJsonPath('props.scopes.edition.homepage.edition.number',101)
          ->assertJsonPath('props.scopes.edition.homepage.registration.individual.state','closed')
          ->assertJsonMissingPath('props.scopes.edition.homepage.edition.created_by');
    }

    public function test_global_defaults_return_to_selected_congress_context_without_changing_edition_scope(): void
    {
        $this->actingAs($this->admin);
        $id=$this->createDraft(101);
        $url='/admin/system-customization?from_edition='.$id;
        $payload=['kind'=>'branding','scope'=>'global','base_version'=>0,'colors'=>\App\Services\SystemCustomization::COLORS];
        $this->postJson($url,$payload)->assertRedirect($url);
        $this->assertDatabaseHas('branding_versions',['congress_edition_id'=>null,'status'=>'published','version'=>1]);
        $this->assertDatabaseMissing('branding_versions',['congress_edition_id'=>$id]);
        $this->postJson('/admin/system-customization?from_edition=invalid',array_replace($payload,['base_version'=>1]))->assertRedirect('/admin/system-customization');
    }

    public function test_branding_publication_is_versioned_contrast_checked_and_admin_only(): void
    {
        $url='/admin/system-customization';
        $colors=\App\Services\SystemCustomization::COLORS;
        $payload=['kind'=>'branding','scope'=>'global','base_version'=>0,'colors'=>$colors];
        $this->postJson($url,$payload)->assertUnauthorized();
        $this->actingAs($this->admin);
        $this->postJson($url,array_replace($payload,['colors'=>array_replace($colors,['primary_color'=>'#FFFFFF'])]))->assertUnprocessable();
        $this->postJson($url,$payload)->assertRedirect($url);
        $this->assertDatabaseHas('branding_versions',['version'=>1,'status'=>'published','primary_color'=>'#032902']);
        self::assertStringContainsString('--brand-deep:#032902;',app(\App\Services\SystemCustomization::class)->css());
        $this->postJson($url,$payload)->assertUnprocessable();
        $this->postJson($url,array_replace($payload,['base_version'=>1,'colors'=>array_replace($colors,['primary_color'=>'#102030'])]))->assertRedirect($url);
        $this->assertDatabaseHas('branding_versions',['version'=>1,'status'=>'retired']);
        $this->assertDatabaseHas('branding_versions',['version'=>2,'status'=>'published','primary_color'=>'#102030']);
        $committee=$this->personnel('committee');$this->acknowledge($committee);$this->establishCommitteeSession($committee);
        $this->postJson($url,$payload)->assertForbidden();
    }

    public function test_brand_images_and_organizers_are_versioned_and_public_only_after_publication(): void
    {
        $url='/admin/system-customization';
        $this->get('/brand/current/logo')->assertRedirect('/brand/mritc-logo.webp');
        $this->actingAs($this->admin);
        $payload=['kind'=>'branding','scope'=>'global','base_version'=>0,'colors'=>\App\Services\SystemCustomization::COLORS];
        $this->post($url,$payload+['system_logo'=>UploadedFile::fake()->image('too-large.png',513,20)],['Accept'=>'application/json'])->assertUnprocessable()->assertJsonValidationErrors('system_logo');
        $this->postJson($url,$payload+['organizers'=>['TEST ONLY Organization','test only organization']])->assertUnprocessable()->assertJsonValidationErrors('organizers');
        $this->post($url,$payload+['system_logo'=>UploadedFile::fake()->image('logo.png',64,64),'system_banner'=>UploadedFile::fake()->image('banner.jpg',1200,400),'organizers'=>['TEST ONLY Organization']],['Accept'=>'application/json'])->assertRedirect($url);
        $custom=app(\App\Services\SystemCustomization::class);
        $old=$custom->branding(null);
        self::assertSame(\App\Services\SystemCustomization::ORGANIZER_CONTACT,$custom::organizerContact($old));
        $logo=$custom::mediaUrl($old,'logo');$banner=$custom::mediaUrl($old,'banner');
        self::assertNotNull($logo);self::assertNotNull($banner);
        $png=$this->get($logo)->assertOk()->assertHeader('Content-Type','image/png')->getContent();
        self::assertStringStartsWith("\x89PNG\r\n\x1a\n",$png);
        $this->get($banner)->assertOk()->assertHeader('Content-Type','image/jpeg');
        $this->get('/brand/current/icon')->assertRedirect($logo);
        $this->get('/brand/image/'.$old->id.'/logo/'.str_repeat('0',64))->assertNotFound();
        $this->get('/', ['X-Inertia'=>'true','X-Inertia-Version'=>(string)app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])->assertOk()->assertJsonPath('props.organizers',['TEST ONLY Organization'])->assertJsonPath('props.bannerUrl',$banner);
        // A palette-only update retains media; explicitly removing it restores the original logo.
        $contact=['organization'=>'TEST ONLY Host','person'=>'TEST ONLY Contact','phone'=>'09123456789','email'=>'host@example.invalid','website'=>'https://example.invalid/contact'];
        $this->postJson($url,array_replace($payload,['base_version'=>1,'organizer_contact'=>array_replace($contact,['website'=>'javascript:alert(1)'])]))->assertUnprocessable()->assertJsonValidationErrors('organizer_contact.website');
        $this->postJson($url,array_replace($payload,['base_version'=>1,'organizer_contact'=>$contact]))->assertRedirect($url);
        $next=$custom->branding(null);
        self::assertSame($contact,$custom::organizerContact($next));
        self::assertSame(\App\Services\SystemCustomization::ORGANIZER_CONTACT,$custom::organizerContact($old));
        self::assertSame($png,$this->get($custom::mediaUrl($next,'logo'))->assertOk()->getContent());
        self::assertSame(['TEST ONLY Organization'],$custom::organizers($next));
        $this->postJson($url,array_replace($payload,['base_version'=>2,'remove_system_logo'=>true,'remove_system_banner'=>true,'update_organizers'=>true]))->assertRedirect($url);
        $current=$custom->branding(null);
        self::assertNull($custom::mediaUrl($current,'logo'));self::assertNull($custom::mediaUrl($current,'banner'));
        self::assertSame([],$custom::organizers($current));
        $this->get('/brand/current/logo')->assertRedirect('/brand/mritc-logo.webp');
        self::assertSame($png,$this->get($logo)->assertOk()->getContent());
        $this->assertDatabaseHas('branding_versions',['id'=>$old->id,'status'=>'retired']);
        $draft=DB::table('branding_versions')->insertGetId(['version'=>4,'status'=>'draft','public_content'=>$old->public_content,'created_by'=>$this->admin->id,'created_at'=>now(),'updated_at'=>now()]);
        $this->get('/brand/image/'.$draft.'/logo/'.hash('sha256',$png))->assertNotFound();
    }

    public function test_password_recovery_template_is_publishable_without_secret_variables(): void
    {
        $this->actingAs($this->admin);
        $url='/admin/system-customization';
        $payload=['kind'=>'password_reset','scope'=>'global','base_version'=>0,'subject'=>'Account recovery for {{recipient_name}}','body'=>'TEST ONLY help','sender'=>'TEST ONLY support','email_color'=>'#032902'];
        $this->postJson($url,array_replace($payload,['subject'=>'{{reset_token}}']))->assertUnprocessable();
        $this->postJson($url,$payload)->assertRedirect($url);
        $custom=app(\App\Services\SystemCustomization::class);
        $id=$custom->templateId('password_reset',999);
        self::assertNotNull($id);
        self::assertSame('TEST ONLY support',$custom->senderName('password_reset',999,$id));
        $this->assertDatabaseHas('email_template_versions',['id'=>$id,'template_key'=>'password_reset','status'=>'published']);
        $evaluation=array_replace($payload,['kind'=>'evaluation_email_verification','subject'=>'Verify for {{congress_title}}']);
        $this->postJson($url,array_replace($evaluation,['subject'=>'{{verification_code}}']))->assertUnprocessable();
        $this->postJson($url,$evaluation)->assertRedirect($url);
        $evaluationId=$custom->templateId('evaluation_email_verification',999);
        self::assertNotNull($evaluationId);self::assertNotSame($id,$evaluationId);
        $rendered=$custom->renderMail((object)['kind'=>'evaluation_email_verification','congress_edition_id'=>999,'email_template_version_id'=>$evaluationId],['subject'=>'Default','body'=>'TEST ONLY code 123456 expires in 10 minutes'],['congress_title'=>'TEST ONLY congress']);
        self::assertSame('Verify for TEST ONLY congress',$rendered['subject']);
        self::assertStringContainsString('123456',$rendered['body']);
        self::assertStringContainsString('10 minutes',$rendered['body']);
    }

    public function test_email_template_publication_rejects_stale_versions_and_preserves_queued_content(): void
    {
        $this->actingAs($this->admin);
        $url='/admin/system-customization';
        $payload=['kind'=>'registration_approved','scope'=>'global','base_version'=>0,'subject'=>'TEST ONLY approved','body'=>'TEST ONLY additional instructions'];
        $this->postJson($url,array_replace($payload,['subject'=>"TEST ONLY\nInvalid"]))->assertUnprocessable();
        $this->postJson($url,$payload)->assertRedirect($url);
        $custom=app(\App\Services\SystemCustomization::class);
        $id=$custom->templateId('registration_approved',999);
        self::assertNotNull($id);
        $message=(object)['email_template_version_id'=>$id,'kind'=>'registration_approved','congress_edition_id'=>999];
        $this->postJson($url,array_replace($payload,['base_version'=>1,'subject'=>'TEST ONLY new']))->assertRedirect($url);
        self::assertNotSame($id,$custom->templateId('registration_approved',999));
        $content=$custom->renderMail($message,['subject'=>'Original','body'=>'Mandatory text','bytes'=>'attachment']);
        self::assertSame('TEST ONLY approved',$content['subject']);
        self::assertSame("Mandatory text\n\nTEST ONLY additional instructions",$content['body']);
        self::assertSame('attachment',$content['bytes']);
        $this->postJson($url,$payload)->assertUnprocessable();
        $this->assertDatabaseHas('email_template_versions',['id'=>$id,'status'=>'retired']);
    }
    public function test_shared_email_design_keeps_messages_and_prior_versions(): void
    {
        $this->actingAs($this->admin);
        $url='/admin/system-customization';
        $payload=['kind'=>'registration_approved','scope'=>'global','base_version'=>0,'subject'=>'TEST ONLY approved','body'=>'TEST ONLY registration message'];
        $this->postJson($url,$payload)->assertRedirect($url);
        $old=DB::table('email_template_versions')->where('template_key','registration_approved')->sole();
        $versions=array_fill_keys(array_keys(\App\Services\SystemCustomization::TEMPLATES),0);$versions['registration_approved']=1;
        $shared=array_replace($payload,['kind'=>'committee_invitation','subject'=>'TEST ONLY invitation','body'=>'','shared_design'=>true,'template_versions'=>$versions,'sender'=>'TEST ONLY common sender','email_color'=>'#032902','email_header'=>'TEST ONLY common heading','email_footer'=>'TEST ONLY footer']);
        $this->postJson($url,array_replace($shared,['template_versions'=>array_replace($versions,['registration_approved'=>0])]))->assertUnprocessable();
        $this->assertDatabaseCount('email_template_versions',1);
        $this->postJson($url,$shared)->assertRedirect($url);
        $active=DB::table('email_template_versions')->whereNull('congress_edition_id')->where('status','published')->get();
        self::assertCount(count($versions),$active);
        foreach($active as $row){$design=\App\Services\EmailTemplateContent::read($row->template_key,$row->subject_template,$row->body_template);self::assertSame('TEST ONLY common sender',$design['sender']);self::assertSame('TEST ONLY common heading',$design['header']);if($row->template_key==='registration_approved'){self::assertSame($old->subject_template,$row->subject_template);self::assertSame($old->body_template,$design['body']);}}
        $this->assertDatabaseHas('email_template_versions',['id'=>$old->id,'status'=>'retired','body_template'=>$old->body_template]);
    }

    public function test_custom_email_rich_content_sender_and_version_are_safe(): void
    {
        $this->actingAs($this->admin);
        $url='/admin/system-customization';
        $prefix=\App\Services\PolicyContent::PREFIX;
        $body=$prefix.json_encode([['tag'=>'strong','children'=>['Hello {{recipient_name}}']],['tag'=>'p','children'=>['For {{congress_title}}']]]);
        $payload=['kind'=>'committee_invitation','scope'=>'global','base_version'=>0,'subject'=>'Invitation for {{recipient_name}}','body'=>$body,'sender'=>'TEST ONLY host','email_color'=>'#032902','email_header'=>'TEST ONLY heading','email_footer'=>'TEST ONLY footer'];
        $this->postJson($url,array_replace($payload,['email_color'=>'#FFFFFF']))->assertUnprocessable();
        $this->postJson($url,array_replace($payload,['sender'=>"Invalid\nSender"]))->assertUnprocessable();
        $this->postJson($url,array_replace($payload,['subject'=>'{{activation_token}}']))->assertUnprocessable();
        $unsafe=$prefix.json_encode([['tag'=>'a','href'=>'javascript:alert(1)','children'=>['unsafe']]]);
        $this->postJson($url,array_replace($payload,['body'=>$unsafe]))->assertUnprocessable();
        $this->postJson($url,$payload)->assertRedirect($url);
        $custom=app(\App\Services\SystemCustomization::class);
        $id=$custom->templateId('committee_invitation',999);
        self::assertNotNull($id);
        self::assertSame('TEST ONLY host',$custom->senderName('committee_invitation',999,$id));
        $message=(object)['email_template_version_id'=>$id,'kind'=>'committee_invitation','congress_edition_id'=>999,'sender_name'=>'TEST ONLY host'];
        $this->postJson($url,array_replace($payload,['base_version'=>1,'sender'=>'TEST ONLY new host']))->assertRedirect($url);
        $content=$custom->renderMail($message,['subject'=>'Original','body'=>'Mandatory content','bytes'=>'attachment'],['recipient_name'=>'<script>','congress_title'=>'TEST ONLY congress']);
        self::assertSame('Invitation for <script>',$content['subject']);
        self::assertStringContainsString('<strong>Hello &lt;script&gt;</strong>',$content['html']);
        self::assertStringNotContainsString('<script>',$content['html']);
        self::assertStringContainsString('Mandatory content',$content['body']);
        self::assertSame('attachment',$content['bytes']);
        self::assertSame('TEST ONLY host',$custom->senderName('committee_invitation',999,$id));
        $message->sender_name='wrong';
        self::assertNull($custom->renderMail($message,['subject'=>'Original','body'=>'Mandatory content']));
    }

    public function test_decision_templates_are_independently_versioned_with_safe_variables(): void
    {
        $this->actingAs($this->admin);
        $custom=app(\App\Services\SystemCustomization::class);
        foreach (['registration_rejected'=>'registration_reference','competition_approved'=>'competition_reference','competition_rejected'=>'competition_reference'] as $kind=>$variable) {
            $payload=['kind'=>$kind,'scope'=>'global','base_version'=>0,'subject'=>'Decision {{'.$variable.'}}','body'=>'TEST ONLY additional','sender'=>'TEST ONLY host','email_color'=>'#032902'];
            $this->postJson('/admin/system-customization',$payload)->assertRedirect();
            $id=$custom->templateId($kind,999);self::assertNotNull($id);
            $content=$custom->renderMail((object)['email_template_version_id'=>$id,'kind'=>$kind,'congress_edition_id'=>999,'sender_name'=>'TEST ONLY host'],['subject'=>'Original','body'=>'Mandatory decision'],[$variable=>'TEST-123']);
            self::assertSame('Decision TEST-123',$content['subject']);
            self::assertStringContainsString('Mandatory decision',$content['body']);
        }
    }

    public function test_email_logo_is_versioned_validated_and_public_without_template_data(): void
    {
        $this->actingAs($this->admin);
        $url='/admin/system-customization';
        $payload=['kind'=>'registration_approved','scope'=>'global','base_version'=>0,'subject'=>'TEST ONLY subject','body'=>'TEST ONLY private template text','sender'=>'TEST ONLY sender','email_color'=>'#032902','email_header'=>'TEST ONLY','email_footer'=>''];
        $this->post($url,$payload+['email_logo'=>UploadedFile::fake()->create('bad.svg',1,'image/svg+xml')],['Accept'=>'application/json'])->assertUnprocessable()->assertJsonValidationErrors('email_logo');
        $this->post($url,$payload+['email_logo'=>UploadedFile::fake()->image('large.png',513,20)],['Accept'=>'application/json'])->assertUnprocessable()->assertJsonValidationErrors('email_logo');
        $this->post($url,$payload+['email_logo'=>UploadedFile::fake()->image('logo.png',32,32)],['Accept'=>'application/json'])->assertRedirect($url);
        $custom=app(\App\Services\SystemCustomization::class);
        $id=$custom->templateId('registration_approved',999);
        $message=(object)['email_template_version_id'=>$id,'kind'=>'registration_approved','congress_edition_id'=>999,'sender_name'=>'TEST ONLY sender'];
        $content=$custom->renderMail($message,['subject'=>'Original','body'=>'Mandatory text']);
        $logoPath=parse_url($content['logo_url'],PHP_URL_PATH);
        $first=$this->get($logoPath)->assertOk()->assertHeader('Content-Type','image/png')->getContent();
        self::assertStringStartsWith("\x89PNG\r\n\x1a\n",$first);
        self::assertStringNotContainsString('TEST ONLY private template text',$first);
        self::assertStringContainsString($content['logo_url'],$content['html']);
        $this->postJson($url,array_replace($payload,['base_version'=>1]))->assertRedirect($url);
        $next=$custom->templateId('registration_approved',999);
        $message->email_template_version_id=$next;
        $kept=$custom->renderMail($message,['subject'=>'Original','body'=>'Mandatory text']);
        self::assertNotSame($content['logo_url'],$kept['logo_url']);
        self::assertSame($first,$this->get(parse_url($kept['logo_url'],PHP_URL_PATH))->assertOk()->getContent());
        // The unnamed route throttles share the authenticated user's request counter.
        // Four publications (including validation failures) and two image reads consume six attempts.
        $this->post($url,array_replace($payload,['base_version'=>2,'email_logo'=>UploadedFile::fake()->image('replacement.jpg',24,24)]),['Accept'=>'application/json'])->assertStatus(429);
        self::assertSame($next,$custom->templateId('registration_approved',999));
        $this->assertDatabaseHas('email_template_versions',['id'=>$next,'version'=>2,'status'=>'published']);
        $this->travel(61)->seconds();
        $this->post($url,array_replace($payload,['base_version'=>2,'email_logo'=>UploadedFile::fake()->image('replacement.jpg',24,24)]),['Accept'=>'application/json'])->assertRedirect($url);
        $message->email_template_version_id=$custom->templateId('registration_approved',999);
        $replacement=$custom->renderMail($message,['subject'=>'Original','body'=>'Mandatory text']);
        self::assertNotSame($first,$this->get(parse_url($replacement['logo_url'],PHP_URL_PATH))->assertOk()->getContent());
        $this->postJson($url,array_replace($payload,['base_version'=>3,'remove_logo'=>true]))->assertRedirect($url);
        $message->email_template_version_id=$custom->templateId('registration_approved',999);
        $removed=$custom->renderMail($message,['subject'=>'Original','body'=>'Mandatory text']);
        self::assertNull($removed['logo_url']);
        self::assertSame($first,$this->get($logoPath)->assertOk()->getContent());
        $this->get('/email-logo/'.$id.'/'.str_repeat('0',64).'.png')->assertNotFound();
    }

}
