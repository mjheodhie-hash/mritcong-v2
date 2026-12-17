<?php

namespace Tests\Integration;

use Illuminate\Support\Facades\DB;

final class RegistrationMigrationRollbackTest extends IntegrationTestCase
{
    public function test_registration_rollback_removes_functions_and_transaction_restores_schema(): void
    {
        // Safety::boot already verified the isolated PostgreSQL identity. Require
        // the exact empty checkpoint before executing any transactional DDL.
        $before = SchemaState::check($this->app);
        self::assertSame(56, $before['public_tables']);
        $tables = SchemaState::tables($this->app);
        $db = DB::connection('pgsql');
        self::assertSame(0, $db->transactionLevel());
        self::assertSame('pgsql', DB::getDefaultConnection());
        $functions = [
            'mritcong_protect_participant_slot',
            'mritcong_protect_registration_history',
        ];
        $functionExists = static fn (string $name): bool => $db->selectOne(
            'SELECT to_regprocedure(?)::text AS procedure_name', ['public.'.$name.'()']
        )->procedure_name !== null;
        $constraintExists = static fn (): bool => $db->table('pg_catalog.pg_constraint')
            ->where('conname', 'settings_id_edition_unique')
            ->whereRaw("conrelid = 'public.edition_settings'::regclass")->exists();
        foreach ($functions as $function) self::assertTrue($functionExists($function));
        self::assertTrue($constraintExists());

        // These later migrations depend on registration tables and composite
        // keys. Invoke their down() methods in reverse dependency order, then
        // exercise the corrected registration down(). Do not alter the ledger,
        // run Artisan rollback, commit DDL, or touch any non-testing database.
        $migrations = [
            SchemaState::TABLE_CONSOLIDATION,
            SchemaState::BULK_MEMBER_VERIFICATION,
            SchemaState::ATTENDANCE_ONLY,
            SchemaState::COMPETITION_AMENDMENTS,
            SchemaState::SNACK_CLAIMS,
            SchemaState::ATTENDEE_IDENTITIES,
            SchemaState::AUTOMATIC_REGISTRATION,
            SchemaState::STRUCTURED_DETAILS,
            SchemaState::TRACKING_EMAIL,
            SchemaState::PERSONAL_BULK_QR,
            SchemaState::EVALUATION_EMAIL,
            SchemaState::REGISTRATION_EMAIL,
            SchemaState::DELIVERY_CORRECTION,
            SchemaState::DELIVERY_VERIFICATION,
            SchemaState::PREFERRED_NAME,
            SchemaState::FREE_REGISTRATION,
            SchemaState::SINGLE_DAY,
            '2026_12_01_162726_create_mritcong_email_foundation',
            '2026_12_01_162137_create_mritcong_evaluation_certificate_foundation',
            '2026_12_01_161643_create_mritcong_competition_foundation',
            '2026_12_01_160044_create_mritcong_attendance_foundation',
            '2026_12_01_155517_create_mritcong_registration_foundation',
        ];
        $db->beginTransaction();
        try {
            $db->statement("SET LOCAL lock_timeout = '5s'");
            foreach ($migrations as $name) {
                $migration = require database_path('migrations/'.$name.'.php');
                $migration->down();
            }
            foreach (['registrations', 'participants', 'registration_counters', 'payment_claims',
                'payment_transactions', 'payment_allocations', 'registration_files',
                'participant_revisions', 'registration_policy_acknowledgments', 'attendee_identities', 'competition_attendee_identities', 'snack_claims', 'competition_amendments'] as $table) {
                self::assertFalse($db->getSchemaBuilder()->hasTable($table), $table.' should be removed');
            }
            foreach ($functions as $function) self::assertFalse($functionExists($function));
            self::assertFalse($constraintExists());
            self::assertSame($before['migrations'], $db->table('migrations')->count());
        } finally {
            // PostgreSQL DDL is transactional. Even an assertion or SQL error
            // must undo the temporary schema changes on this same connection.
            $db->rollBack();
        }
        self::assertSame(0, $db->transactionLevel());
        self::assertSame($tables, SchemaState::tables($this->app));
        foreach ($functions as $function) self::assertTrue($functionExists($function));
        self::assertTrue($constraintExists());
        self::assertSame($before, SchemaState::check($this->app));
    }
    public function test_attendance_only_migration_preserves_entry_and_refuses_retired_history(): void
    {
        $before = SchemaState::check($this->app);
        $db = DB::connection('pgsql');
        $migration = require database_path('migrations/'.SchemaState::ATTENDANCE_ONLY.'.php');
        $db->beginTransaction();
        try {
            // Recreate the previous schema inside this disposable transaction.
            $migration->down();
            self::assertTrue($db->getSchemaBuilder()->hasTable('snack_claims'));
            $now = now();
            $admin = $db->table('users')->insertGetId(['name'=>'Local migration test','email'=>'attendance-migration@example.invalid','password'=>'inert','account_type'=>'super_admin','is_active'=>true,'email_verified_at'=>$now,'created_at'=>$now,'updated_at'=>$now]);
            $edition = $db->table('congress_editions')->insertGetId(['edition_number'=>88,'year'=>2026,'title'=>'Historical attendance test','slug'=>'attendance-migration-test','status'=>'archived','is_current'=>false,'congress_date'=>'2026-12-15','created_at'=>$now,'updated_at'=>$now]);
            $setting = $db->table('edition_settings')->insertGetId(['congress_edition_id'=>$edition,'version'=>1,'created_by'=>$admin,'created_at'=>$now,'updated_at'=>$now]);
            $school = $db->table('institutions')->insertGetId(['name'=>'Historical test institution','is_active'=>true,'created_at'=>$now,'updated_at'=>$now]);
            $reg = $db->table('registrations')->insertGetId(['public_id'=>(string)\Illuminate\Support\Str::uuid(),'reference_code'=>'ATT-IND-000001','congress_edition_id'=>$edition,'edition_setting_id'=>$setting,'institution_id'=>$school,'institution_name_snapshot'=>'Historical test institution','kind'=>'individual','source'=>'public','status'=>'approved','contact_name'=>'Historical attendee','contact_email'=>'historical@example.invalid','contact_number'=>'00000000000','participant_count'=>1,'paid_slots'=>1,'unit_fee_centavos'=>50000,'gross_centavos'=>50000,'amount_due_centavos'=>50000,'pricing_snapshot'=>'{}','submitted_at'=>$now,'reviewed_by'=>$admin,'reviewed_at'=>$now,'approved_at'=>$now,'created_at'=>$now,'updated_at'=>$now]);
            $person = $db->table('participants')->insertGetId(['public_id'=>(string)\Illuminate\Support\Str::uuid(),'participant_code'=>'ATT-IND-000001-01','registration_id'=>$reg,'slot_number'=>1,'occupant_version'=>1,'full_name'=>'Historical attendee','normalized_name'=>'historical attendee','email'=>'historical@example.invalid','contact_number'=>'00000000000','role'=>'faculty','fee_class'=>'paid','slot_fee_centavos'=>50000,'status'=>'active','created_at'=>$now,'updated_at'=>$now]);
            $scan = ['congress_edition_id'=>$edition,'actor_user_id'=>$admin,'operation'=>'manual_check_in','result'=>'success','created_at'=>$now,'completed_at'=>$now,'response_metadata'=>'{"result":"success","checkpoint":"entry"}'];
            $entry = $db->table('attendance_scan_requests')->insertGetId($scan+['request_id'=>(string)\Illuminate\Support\Str::uuid(),'request_fingerprint'=>str_repeat('a',64),'checkpoint'=>'entry']);
            $record = ['public_id'=>(string)\Illuminate\Support\Str::uuid(),'congress_edition_id'=>$edition,'registration_id'=>$reg,'participant_id'=>$person,'occupant_version'=>1,'scan_request_id'=>$entry,'source'=>'manual','recorded_by'=>$admin,'checked_in_at'=>$now,'recorded_at'=>$now,'reason'=>'Historical attendance verification'];
            $attendance = $db->table('attendance_records')->insertGetId($record);
            $entryBefore = (array)$db->table('attendance_scan_requests')->where('id',$entry)->first();
            unset($entryBefore['checkpoint']);
            $attendanceBefore = (array)$db->table('attendance_records')->where('id',$attendance)->first();

            $db->beginTransaction();
            try {
                $retired = $db->table('attendance_scan_requests')->insertGetId($scan+['request_id'=>(string)\Illuminate\Support\Str::uuid(),'request_fingerprint'=>str_repeat('b',64),'checkpoint'=>'am_snack']);
                try {
                    $migration->up();
                    self::fail('Non-entry scan request must block removal.');
                } catch (\RuntimeException $e) {
                    self::assertStringContainsString('refusing removal',$e->getMessage());
                }
                $claim = array_replace($record,['public_id'=>(string)\Illuminate\Support\Str::uuid(),'scan_request_id'=>$retired,'checkpoint'=>'am_snack']);
                $db->table('snack_claims')->insert($claim);
                try {
                    $migration->up();
                    self::fail('Retired claim must block removal.');
                } catch (\RuntimeException $e) {
                    self::assertStringContainsString('refusing removal',$e->getMessage());
                }
                self::assertSame(1,$db->table('snack_claims')->count());
                self::assertTrue($db->getSchemaBuilder()->hasColumn('attendance_scan_requests','checkpoint'));
            } finally {
                // Only local synthetic test rows are undone, never historical production rows.
                $db->rollBack();
            }

            $migration->up();
            self::assertFalse($db->getSchemaBuilder()->hasTable('snack_claims'));
            self::assertFalse($db->getSchemaBuilder()->hasColumn('attendance_scan_requests','checkpoint'));
            self::assertSame($entryBefore,(array)$db->table('attendance_scan_requests')->where('id',$entry)->first());
            self::assertSame($attendanceBefore,(array)$db->table('attendance_records')->where('id',$attendance)->first());
            self::assertSame(1,$db->table('attendee_identities')->where('participant_id',$person)->count());
        } finally {
            $db->rollBack();
        }
        self::assertSame($before,SchemaState::check($this->app));
    }

    public function test_single_date_migration_preserves_confirmed_and_ambiguous_history(): void
    {
        $before = SchemaState::check($this->app);
        $db = DB::connection('pgsql');
        $db->beginTransaction();
        try {
            $migration = require database_path('migrations/'.SchemaState::SINGLE_DAY.'.php');
            $migration->down();
            $base = ['year'=>2034,'title'=>'TEST ONLY history','status'=>'archived','is_current'=>false,'published_at'=>now(),'archived_at'=>now(),'created_at'=>now(),'updated_at'=>now()];
            $equal = $db->table('congress_editions')->insertGetId($base + ['edition_number'=>101,'slug'=>'test-only-same-date','start_date'=>'2034-11-10','end_date'=>'2034-11-10']);
            $ambiguous = $db->table('congress_editions')->insertGetId($base + ['edition_number'=>102,'slug'=>'test-only-range','start_date'=>'2034-11-11','end_date'=>'2034-11-12']);
            $partial = $db->table('congress_editions')->insertGetId($base + ['edition_number'=>103,'slug'=>'test-only-partial','start_date'=>null,'end_date'=>'2034-11-13']);
            $admin = $db->table('users')->insertGetId(['name'=>'TEST ONLY','email'=>'single-day-migration@example.invalid','password'=>\Illuminate\Support\Facades\Hash::make('Integration-only!42'),'account_type'=>'super_admin','is_active'=>true,'email_verified_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
            $setting = $db->table('edition_settings')->insertGetId(['congress_edition_id'=>$equal,'version'=>1,'status'=>'published','attendance_enabled'=>true,'attendance_opens_at'=>'2034-11-10 00:00:00+08','attendance_closes_at'=>'2034-11-10 17:00:00+08','created_by'=>$admin,'published_by'=>$admin,'published_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
            // The old application must not be migrated while an edition is active.
            $db->table('congress_editions')->where('id',$equal)->update(['status'=>'published','is_current'=>true]);
            try {
                $migration->up();
                self::fail('Active edition should block migration.');
            } catch (\RuntimeException $e) {
                self::assertStringContainsString('archive the current congress',$e->getMessage());
            }
            $db->table('congress_editions')->where('id',$equal)->update(['status'=>'archived','is_current'=>false]);
            $migration->up();
            self::assertSame('2034-11-10',$db->table('congress_editions')->where('id',$equal)->value('congress_date'));
            self::assertNull($db->table('congress_editions')->where('id',$ambiguous)->value('congress_date'));
            self::assertEquals(['start_date'=>'2034-11-11','end_date'=>'2034-11-12'],json_decode($db->table('congress_editions')->where('id',$ambiguous)->value('legacy_date_range'),true));
            self::assertEquals(['start_date'=>null,'end_date'=>'2034-11-13'],json_decode($db->table('congress_editions')->where('id',$partial)->value('legacy_date_range'),true));
            $history = json_decode($db->table('edition_settings')->where('id',$setting)->value('legacy_attendance_window'),true);
            self::assertTrue($history['enabled']);
            self::assertSame('2034-11-10T17:00:00+08:00',\Carbon\CarbonImmutable::parse($history['closes_at'])->setTimezone('Asia/Manila')->toIso8601String());
            self::assertFalse($db->getSchemaBuilder()->hasColumn('congress_editions','start_date'));
            self::assertFalse($db->getSchemaBuilder()->hasColumn('edition_settings','attendance_opens_at'));
            $migration->down();
            self::assertSame('2034-11-12',$db->table('congress_editions')->where('id',$ambiguous)->value('end_date'));
            self::assertTrue((bool)$db->table('edition_settings')->where('id',$setting)->value('attendance_enabled'));
        } finally {
            $db->rollBack();
        }
        self::assertSame($before,SchemaState::check($this->app));
    }
}
