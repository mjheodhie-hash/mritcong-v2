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
        return array_replace(['revision' => $this->revision($id), 'reason' => 'Integration test only', 'confirmed' => true, 'password' => self::PASSWORD], $changes);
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
        $this->postJson(self::URL, $this->fields())->assertUnprocessable()->assertJsonValidationErrors(['edition_number', 'slug']);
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

    public function test_publication_requires_password_complete_details_and_future_dates(): void
    {
        $this->actingAs($this->admin);
        $id = $this->createDraft();
        $this->postJson(self::URL.'/'.$id.'/publish', $this->confirmation($id, ['password' => 'incorrect']))->assertUnprocessable()->assertJsonValidationErrors('password');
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
