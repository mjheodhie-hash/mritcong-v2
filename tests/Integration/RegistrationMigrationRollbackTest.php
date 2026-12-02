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
        self::assertSame(55, $before['public_tables']);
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
                'participant_revisions', 'registration_policy_acknowledgments'] as $table) {
                self::assertFalse($db->getSchemaBuilder()->hasTable($table), $table.' should be removed');
            }
            foreach ($functions as $function) self::assertFalse($functionExists($function));
            self::assertFalse($constraintExists());
            self::assertSame(13, $db->table('migrations')->count());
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
}
