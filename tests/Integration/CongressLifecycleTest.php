<?php

namespace Tests\Integration;

use App\Models\User;
use App\Services\PersonnelManagement;
use App\Services\PersonnelPrivacy;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Carbon;

final class CongressLifecycleTest extends IntegrationTestCase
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

    private function fields(int $number = 101, array $changes = []): array
    {
        return array_replace([
            'edition_number' => $number, 'year' => 2035, 'title' => 'TEST ONLY edition '.$number,
            'slug' => 'integration-test-'.$number, 'theme' => 'TEST ONLY theme',
            'host_institution' => 'TEST ONLY institution', 'venue' => 'TEST ONLY venue',
            'start_date' => '2035-01-20', 'end_date' => '2035-01-21', 'capacity' => 100,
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
        return array_replace(['revision' => $this->revision($id), 'confirmed' => true], $changes);
    }

    private function auditCount(int $id, string $action): int
    {
        return DB::table('audit_logs')->where('congress_edition_id', $id)->where('action', $action)->where('result', 'success')->count();
    }

    public function test_draft_edit_publication_and_archival_with_audit_history(): void
    {
        $this->actingAs($this->admin);
        $id = $this->createDraft();
        self::assertSame(1, $this->auditCount($id, 'edition.created'));
        $revision = $this->revision($id);
        $this->patchJson(self::URL.'/'.$id, [...$this->fields(101, ['capacity' => 150]), 'revision' => $revision])->assertRedirect(self::URL);
        $this->assertDatabaseHas('congress_editions', ['id' => $id, 'capacity' => 150, 'status' => 'draft']);
        self::assertSame(1, $this->auditCount($id, 'edition.updated'));
        $this->postJson(self::URL.'/'.$id.'/publish', $this->confirmation($id))->assertRedirect(self::URL);
        $this->assertDatabaseHas('congress_editions', ['id' => $id, 'status' => 'published', 'is_current' => true]);
        self::assertSame(1, $this->auditCount($id, 'edition.published'));
        $this->postJson(self::URL.'/'.$id.'/archive', $this->confirmation($id))->assertUnprocessable();
        self::assertSame(0, $this->auditCount($id, 'edition.archived'));
        $this->travelTo(Carbon::parse('2035-01-22 10:00:00', 'Asia/Manila'));
        $this->postJson(self::URL.'/'.$id.'/archive', $this->confirmation($id))->assertRedirect(self::URL);
        $this->assertDatabaseHas('congress_editions', ['id' => $id, 'status' => 'archived', 'is_current' => false]);
        self::assertSame(1, $this->auditCount($id, 'edition.archived'));
        $this->patchJson(self::URL.'/'.$id, [...$this->fields(), 'revision' => $this->revision($id)])->assertForbidden();
        $this->postJson(self::URL.'/'.$id.'/publish', $this->confirmation($id))->assertForbidden();
        self::assertSame(1, $this->auditCount($id, 'edition.updated'));
        self::assertSame(1, $this->auditCount($id, 'edition.published'));
    }

    public function test_validation_and_duplicate_editions_do_not_create_records(): void
    {
        $this->actingAs($this->admin);
        $this->postJson(self::URL, $this->fields(101, ['capacity' => 0, 'end_date' => '2035-01-19']))->assertUnprocessable()->assertJsonValidationErrors(['capacity', 'end_date']);
        $this->assertDatabaseCount('congress_editions', 0);
        $id = $this->createDraft();
        $this->postJson(self::URL, $this->fields())->assertUnprocessable()->assertJsonValidationErrors(['edition_number']);
        $this->assertDatabaseCount('congress_editions', 1);
        self::assertSame(1, $this->auditCount($id, 'edition.created'));
    }

    public function test_stale_revision_is_rejected_without_modification(): void
    {
        $this->actingAs($this->admin);
        $id = $this->createDraft();
        $old = $this->revision($id);
        $this->patchJson(self::URL.'/'.$id, [...$this->fields(101, ['capacity' => 120]), 'revision' => $old])->assertRedirect(self::URL);
        $this->patchJson(self::URL.'/'.$id, [...$this->fields(101, ['capacity' => 999]), 'revision' => $old])->assertUnprocessable()->assertJsonValidationErrors('revision');
        $this->assertDatabaseHas('congress_editions', ['id' => $id, 'capacity' => 120]);
        self::assertSame(1, $this->auditCount($id, 'edition.updated'));
    }

    public function test_publication_requires_confirmation_complete_details_and_future_dates(): void
    {
        $this->actingAs($this->admin);
        $id = $this->createDraft();
        $this->postJson(self::URL.'/'.$id.'/publish', $this->confirmation($id, ['confirmed' => false]))->assertUnprocessable()->assertJsonValidationErrors('confirmed');
        $incomplete = $this->createDraft(102, ['theme' => null]);
        $this->postJson(self::URL.'/'.$incomplete.'/publish', $this->confirmation($incomplete))->assertUnprocessable();
        $past = $this->createDraft(103, ['start_date' => '2035-01-01', 'end_date' => '2035-01-02']);
        $this->postJson(self::URL.'/'.$past.'/publish', $this->confirmation($past))->assertUnprocessable();
        $this->assertDatabaseCount('edition_settings', 0);
        self::assertSame(0, DB::table('congress_editions')->where('is_current', true)->count());
        self::assertSame(0, DB::table('audit_logs')->where('action', 'edition.published')->count());
    }

    public function test_only_one_current_edition_is_allowed_by_service_and_database(): void
    {
        $this->actingAs($this->admin);
        $first = $this->createDraft();
        $second = $this->createDraft(102);
        $this->postJson(self::URL.'/'.$first.'/publish', $this->confirmation($first))->assertRedirect(self::URL);
        $this->postJson(self::URL.'/'.$second.'/publish', $this->confirmation($second))->assertUnprocessable();
        try {
            DB::transaction(fn () => DB::table('congress_editions')->where('id', $second)->update(['status' => 'published', 'is_current' => true]));
            self::fail('PostgreSQL accepted a second current edition.');
        } catch (QueryException $e) {
            self::assertSame('23505', $e->errorInfo[0]);
        }
        self::assertSame(1, DB::table('congress_editions')->where('is_current', true)->count());
        self::assertSame(0, $this->auditCount($second, 'edition.published'));
    }

    public function test_guest_and_committee_cannot_access_edition_management(): void
    {
        $this->postJson(self::URL, $this->fields())->assertUnauthorized();
        $committee = $this->personnel('committee');
        $this->acknowledge($committee);
        $this->actingAs($committee)->withSession([PersonnelManagement::SESSION_GENERATION => 0]);
        $this->postJson(self::URL, $this->fields())->assertForbidden();
        $this->assertDatabaseCount('congress_editions', 0);
    }

    public function test_one_creation_workflow_generates_official_and_configured_qa_identifiers(): void
    {
        $this->actingAs($this->admin);
        $fields = $this->fields(11);
        unset($fields['title'], $fields['slug']);
        $missingHost = $fields;
        unset($missingHost['host_institution']);
        $this->postJson(self::URL, $missingHost)->assertUnprocessable()->assertJsonValidationErrors('host_institution');
        foreach (['', '   ', str_repeat('a', 256), ['not a string']] as $invalidHost) {
            $this->postJson(self::URL, [...$fields, 'host_institution' => $invalidHost])->assertUnprocessable()->assertJsonValidationErrors('host_institution');
        }
        $this->assertDatabaseCount('congress_editions', 0);
        $fields['host_institution'] = 'TEST ONLY host institution A';
        $this->postJson(self::URL, $fields)->assertRedirect(self::URL);
        $official = DB::table('congress_editions')->where('edition_number', 11)->first();
        self::assertSame('11th MIMAROPA Regional IT Congress', $official->title);
        self::assertSame('11th-mimaropa-regional-it-congress', $official->slug);
        self::assertSame('TEST ONLY host institution A', $official->host_institution);
        $this->patchJson(self::URL.'/'.$official->id, [...$fields, 'host_institution' => '', 'revision' => $this->revision($official->id)])->assertUnprocessable()->assertJsonValidationErrors('host_institution');
        $this->patchJson(self::URL.'/'.$official->id, [...$fields, 'edition_number' => 22, 'host_institution' => 'TEST ONLY renamed host', 'slug' => 'qa-forged', 'title' => 'Forged', 'revision' => $this->revision($official->id)])->assertRedirect(self::URL);
        $this->assertDatabaseHas('congress_editions', ['id' => $official->id, 'title' => '22nd MIMAROPA Regional IT Congress', 'slug' => $official->slug, 'host_institution' => 'TEST ONLY renamed host']);
        $this->postJson(self::URL, [...$fields, 'edition_number' => 32768])->assertUnprocessable()->assertJsonValidationErrors('edition_number');
        $this->postJson(self::URL, [...$fields, 'edition_number' => 23, 'host_institution' => 'TEST ONLY host institution B', 'is_qa' => true, 'slug' => 'qa-forged'])->assertRedirect(self::URL);
        $this->assertDatabaseHas('congress_editions', ['edition_number' => 23, 'slug' => '23rd-mimaropa-regional-it-congress', 'host_institution' => 'TEST ONLY host institution B']);
        config(['mail.qa.creation_edition_number' => 'invalid']);
        $this->postJson(self::URL, [...$fields, 'edition_number' => 99])->assertStatus(503);
        config(['mail.qa.creation_edition_number' => '99']);
        $this->postJson(self::URL, [...$fields, 'edition_number' => 98])->assertUnprocessable()->assertJsonValidationErrors('edition_number');
        $this->postJson(self::URL, [...$fields, 'edition_number' => 99, 'capacity' => 0])->assertUnprocessable()->assertJsonValidationErrors('capacity');
        $this->postJson(self::URL, [...$fields, 'edition_number' => 99])->assertRedirect(self::URL);
        $qa = DB::table('congress_editions')->where('slug', 'like', 'qa-%')->first();
        self::assertSame(99, (int) $qa->edition_number);
        self::assertSame('99th MIMAROPA Regional IT Congress', $qa->title);
        self::assertMatchesRegularExpression('/^qa-99th-mimaropa-regional-it-congress-[a-f0-9-]+$/D', $qa->slug);
        $this->postJson(self::URL, [...$fields, 'edition_number' => 99])->assertUnprocessable()->assertJsonValidationErrors('edition_number');
        config(['mail.qa.creation_edition_number' => '']);
        $this->patchJson(self::URL.'/'.$qa->id, [...$fields, 'edition_number' => 99, 'slug' => 'forged', 'revision' => $this->revision($qa->id)])->assertRedirect(self::URL);
        $this->assertDatabaseHas('congress_editions', ['id' => $qa->id, 'slug' => $qa->slug]);
        $this->get(self::URL, ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])->assertOk()->assertJsonPath('props.nextEditionNumber', 24);
        $this->postJson(self::URL.'/'.$qa->id.'/publish', $this->confirmation($qa->id))->assertRedirect(self::URL);
        $this->get('/', ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])->assertOk()->assertJsonPath('props.edition.is_qa', true)->assertJsonPath('props.edition.number', 99);
        $policy = new \App\Services\QaMailPolicy(['enabled' => true, 'edition_slug' => $qa->slug, 'recipients' => 'qa@example.invalid', 'not_before' => '2035-01-10T00:00:00Z']);
        self::assertTrue($policy->allowsEdition(DB::table('congress_editions')->where('id', $qa->id)->first()));
        self::assertFalse($policy->allowsEdition($official));
        $this->travelTo(Carbon::parse('2035-01-22 10:00:00', 'Asia/Manila'));
        $this->postJson(self::URL.'/'.$qa->id.'/archive', $this->confirmation($qa->id))->assertRedirect(self::URL);
        $this->get('/', ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])->assertOk()->assertJsonPath('props.edition', null);
        $this->get('/dashboard', ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])->assertOk()->assertJsonPath('props.stats.totalCongresses', 2)->assertJsonPath('props.stats.pastCongresses', 0)->assertJsonPath('props.history', []);
    }

    public function test_admin_without_privacy_acknowledgment_is_blocked(): void
    {
        // A newly published policy requires a new acknowledgment; preserve the old one.
        $content = 'TEST ONLY replacement notice';
        DB::table('privacy_policies')->where('id', $this->policyId)->update(['status' => 'retired', 'retired_at' => now()]);
        DB::table('privacy_policies')->insert([
            'audience' => 'personnel', 'version' => 2, 'title' => 'TEST ONLY v2', 'content' => $content,
            'content_hash' => hash('sha256', $content), 'status' => 'published', 'created_by' => $this->admin->id,
            'published_by' => $this->admin->id, 'published_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($this->admin)->postJson(self::URL, $this->fields())->assertForbidden()->assertJsonStructure(['privacy_url']);
        $this->assertDatabaseCount('congress_editions', 0);
    }
}
