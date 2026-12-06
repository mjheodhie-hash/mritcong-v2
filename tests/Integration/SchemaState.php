<?php

namespace Tests\Integration;

use Illuminate\Foundation\Application;
use RuntimeException;

final class SchemaState
{
    public const EVALUATION_EMAIL = '2026_12_06_120000_add_shared_evaluation_email_access';
    public const REGISTRATION_EMAIL = '2026_12_06_110000_create_registration_email_verifications';
    public const SINGLE_DAY = '2026_12_06_060000_use_single_congress_date';
    public const DELIVERY_CORRECTION = '2026_12_06_100000_allow_unverified_certificate_email_correction';
    public const DELIVERY_VERIFICATION = '2026_12_06_090000_add_certificate_delivery_verification';
    public const PREFERRED_NAME = '2026_12_06_080000_add_preferred_certificate_name';
    public const FREE_REGISTRATION = '2026_12_06_070000_allow_free_participant_registration';

    public static function tables(Application $app): array
    {
        $db = $app->make('db')->connection('pgsql');
        Safety::identity($db->getPdo());
        return $db->table('pg_catalog.pg_tables')->where('schemaname', 'public')->orderBy('tablename')->pluck('tablename')->all();
    }

    public static function expectedMigrations(bool $legacy = false): array
    {
        $files = glob(dirname(__DIR__, 2).'/database/migrations/*.php');
        $names = array_map(fn ($file) => basename($file, '.php'), $files ?: []);
        sort($names);
        if (count($names) !== 20 || end($names) !== self::EVALUATION_EMAIL || !in_array(self::REGISTRATION_EMAIL,$names,true) || !in_array(self::DELIVERY_CORRECTION,$names,true) || !in_array(self::DELIVERY_VERIFICATION,$names,true) || !in_array(self::PREFERRED_NAME,$names,true) || !in_array(self::FREE_REGISTRATION,$names,true) || !in_array(self::SINGLE_DAY,$names,true)) {
            throw new RuntimeException('Unexpected migration inventory for single-date A7.3.');
        }
        return $legacy ? array_values(array_diff($names,[self::SINGLE_DAY,self::FREE_REGISTRATION,self::PREFERRED_NAME,self::DELIVERY_VERIFICATION,self::DELIVERY_CORRECTION,self::REGISTRATION_EMAIL,self::EVALUATION_EMAIL])) : $names;
    }

    public static function check(Application $app, bool $legacy = false): array
    {
        $db = $app->make('db')->connection('pgsql');
        $tables = self::tables($app);
        $required = ['migrations', 'users', 'sessions', 'congress_editions', 'edition_settings', 'institutions', 'edition_institutions', 'edition_schedule_items', 'edition_payment_methods', 'edition_memberships', 'committee_invitations', 'privacy_policies', 'privacy_acknowledgments', 'audit_logs', 'email_messages', 'email_delivery_attempts', 'jobs'];
        $schema = $db->getSchemaBuilder();
        if (count($tables) !== ($legacy?55:56) || array_diff($required, $tables) || !$schema->hasColumn('users', 'session_generation')) {
            throw new RuntimeException('Required integration tables or session-generation column missing.');
        }
        if ($schema->hasTable('registration_email_verifications') === $legacy) throw new RuntimeException('Unexpected registration email verification schema.');
        if (!$legacy && !$schema->hasColumn('registration_email_verifications','participant_id')) throw new RuntimeException('Shared evaluation email schema missing.');
        if ($db->table('migrations')->orderBy('migration')->pluck('migration')->all() !== self::expectedMigrations($legacy)) {
            throw new RuntimeException('Migration inventory differs from this checkpoint.');
        }
        foreach (['congress_date','legacy_date_range'] as $column) {
            if ($schema->hasColumn('congress_editions',$column) === $legacy) throw new RuntimeException('Unexpected congress date schema.');
        }
        foreach (['start_date','end_date'] as $column) {
            if ($schema->hasColumn('congress_editions',$column) !== $legacy) throw new RuntimeException('Unexpected legacy date schema.');
        }
        foreach (['attendance_enabled','attendance_opens_at','attendance_closes_at'] as $column) {
            if ($schema->hasColumn('edition_settings',$column) !== $legacy) throw new RuntimeException('Unexpected attendance timing schema.');
        }
        if ($schema->hasColumn('edition_settings','legacy_attendance_window') === $legacy) throw new RuntimeException('Unexpected attendance history schema.');
        if ($schema->hasColumn('evaluation_submissions','certificate_delivery_email') === $legacy) throw new RuntimeException('Unexpected delivery verification schema.');
        if ($schema->hasColumn('evaluation_submissions','preferred_certificate_name') === $legacy) throw new RuntimeException('Unexpected certificate-name schema.');
        $nonempty = [];
        foreach ($tables as $table) {
            if ($table !== 'migrations' && $db->table($table)->exists()) {
                $nonempty[] = $table;
            }
        }
        if ($nonempty !== []) {
            throw new RuntimeException('Unexpected retained rows in local test tables: '.implode(', ', $nonempty));
        }
        return ['migrations' => count(self::expectedMigrations($legacy)), 'public_tables' => count($tables), 'application_tables_with_rows' => 0, 'session_generation_column' => true, 'congress_date_column'=>!$legacy, 'attendance_window_columns'=>$legacy];
    }
}
