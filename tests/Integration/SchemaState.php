<?php

namespace Tests\Integration;

use Illuminate\Foundation\Application;
use RuntimeException;

final class SchemaState
{
    public const TABLE_CONSOLIDATION = '2026_12_18_000000_consolidate_retired_tables';
    public const BULK_MEMBER_VERIFICATION = '2026_12_17_200000_add_bulk_member_verification';
    public const COMPETITION_AMENDMENTS = '2026_12_16_200000_create_competition_amendments';
    public const ATTENDANCE_ONLY = '2026_12_17_100000_remove_retired_snack_tracking';
    public const SNACK_CLAIMS = '2026_12_13_120000_create_snack_claims';
    public const ATTENDEE_IDENTITIES = '2026_12_13_040000_create_attendee_identities';
    public const AUTOMATIC_REGISTRATION = '2026_12_13_030000_add_automatic_registration_availability';
    public const STRUCTURED_DETAILS = '2026_12_11_050000_add_structured_attendee_details';
    public const TRACKING_EMAIL = '2026_12_11_040000_add_tracking_email_verification';
    public const PERSONAL_BULK_QR = '2026_12_11_030000_allow_personal_bulk_qr_credentials';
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
        if (count($names) !== 30 || end($names) !== self::TABLE_CONSOLIDATION || !in_array(self::BULK_MEMBER_VERIFICATION,$names,true) || !in_array(self::ATTENDANCE_ONLY,$names,true) || !in_array(self::COMPETITION_AMENDMENTS,$names,true) || !in_array(self::SNACK_CLAIMS,$names,true) || !in_array(self::ATTENDEE_IDENTITIES,$names,true) || !in_array(self::AUTOMATIC_REGISTRATION,$names,true) || !in_array(self::STRUCTURED_DETAILS,$names,true) || !in_array(self::TRACKING_EMAIL,$names,true) || !in_array(self::PERSONAL_BULK_QR,$names,true) || !in_array(self::REGISTRATION_EMAIL,$names,true) || !in_array(self::DELIVERY_CORRECTION,$names,true) || !in_array(self::DELIVERY_VERIFICATION,$names,true) || !in_array(self::PREFERRED_NAME,$names,true) || !in_array(self::FREE_REGISTRATION,$names,true) || !in_array(self::SINGLE_DAY,$names,true)) {
            throw new RuntimeException('Unexpected migration inventory for single-date A7.3.');
        }
        return $legacy ? array_values(array_diff($names,[self::SINGLE_DAY,self::FREE_REGISTRATION,self::PREFERRED_NAME,self::DELIVERY_VERIFICATION,self::DELIVERY_CORRECTION,self::REGISTRATION_EMAIL,self::EVALUATION_EMAIL,self::PERSONAL_BULK_QR,self::TRACKING_EMAIL,self::STRUCTURED_DETAILS,self::AUTOMATIC_REGISTRATION,self::ATTENDEE_IDENTITIES,self::SNACK_CLAIMS,self::COMPETITION_AMENDMENTS,self::ATTENDANCE_ONLY,self::BULK_MEMBER_VERIFICATION,self::TABLE_CONSOLIDATION])) : $names;
    }

    public static function check(Application $app, bool $legacy = false): array
    {
        $db = $app->make('db')->connection('pgsql');
        $tables = self::tables($app);
        $required = ['migrations', 'users', 'sessions', 'congress_editions', 'edition_settings', 'institutions', 'edition_institutions', 'edition_schedule_items', 'edition_payment_methods', 'edition_memberships', 'committee_invitations', 'privacy_policies', 'privacy_acknowledgments', 'audit_logs', 'email_messages', 'email_delivery_attempts', 'jobs'];
        $finalTables = [
            'attendance_records', 'attendance_scan_requests', 'attendee_identities', 'audit_logs', 'branding_versions',
            'cache', 'cache_locks', 'certificate_templates', 'certificates', 'committee_invitations',
            'competition_amendments', 'competition_members', 'competition_payment_allocations', 'competition_payment_claims', 'competition_policy_acknowledgments',
            'competition_registrations', 'competition_submissions', 'competition_versions', 'competitions', 'congress_editions',
            'edition_institutions', 'edition_memberships', 'edition_payment_methods', 'edition_schedule_items', 'edition_settings',
            'email_delivery_attempts', 'email_messages', 'email_template_versions', 'evaluation_answers',
            'evaluation_question_groups', 'evaluation_questions', 'evaluation_submissions', 'evaluation_versions', 'failed_jobs',
            'institutions', 'jobs', 'migrations', 'participant_access_credentials', 'participant_revisions',
            'participants', 'password_reset_tokens', 'payment_allocations', 'payment_claims', 'payment_transactions',
            'privacy_acknowledgments', 'privacy_policies', 'qr_credentials', 'registration_counters', 'registration_email_verifications',
            'registration_files', 'registration_policy_acknowledgments', 'registrations', 'representative_access_credentials', 'sessions',
            'users',
        ];
        $sortedTables = $tables; sort($sortedTables, SORT_STRING);
        if (!$legacy && $sortedTables !== $finalTables) throw new RuntimeException('Exact Phase 26 public table names differ.');
        $schema = $db->getSchemaBuilder();
        if (count($tables) !== 55 || array_diff($required, $tables) || !$schema->hasColumn('users', 'session_generation')) {
            throw new RuntimeException('Required integration tables or session-generation column missing.');
        }
        foreach (['attendee_identities','competition_amendments'] as $table) if ($schema->hasTable($table) === $legacy) throw new RuntimeException('Unexpected attendee identity schema.');
        foreach (['job_batches','email_attachments','evaluation_access_extensions'] as $table) if ($schema->hasTable($table) !== $legacy) throw new RuntimeException('Unexpected retired table: '.$table);
        if ($schema->hasColumn('evaluation_submissions','evaluation_access_extension_id') !== $legacy || $schema->hasColumn('competition_versions','entry_capacity') !== $legacy) throw new RuntimeException('Unexpected retired columns.');
        if ($schema->hasTable('competition_attendee_identities')) throw new RuntimeException('Redundant competition identity table still exists.');
        foreach (['attendee_identity_id','identity_linked_at','legacy_competition_identity_id','legacy_competition_code'] as $column) {
            if ($schema->hasColumn('competition_members',$column) === $legacy) throw new RuntimeException('Unexpected consolidated identity schema.');
        }
        if ($schema->hasTable('snack_claims') || $schema->hasColumn('attendance_scan_requests','checkpoint')) throw new RuntimeException('Unexpected attendance checkpoint schema.');
        if ($schema->hasColumn('edition_settings','automatic_registration') === $legacy) throw new RuntimeException('Unexpected automatic registration schema.');
        foreach (['education_level','program','year_level'] as $column) if ($schema->hasColumn('participants',$column) === $legacy) throw new RuntimeException('Unexpected structured participant schema.');
        if ($schema->hasColumn('institutions','directory_requested_at') === $legacy || $schema->hasColumn('institutions','directory_request_address') === $legacy) throw new RuntimeException('Unexpected institution request schema.');
        if ($schema->hasColumn('registrations','institution_address_snapshot') === $legacy) throw new RuntimeException('Unexpected institution address schema.');
        if ($schema->hasTable('registration_email_verifications') === $legacy) throw new RuntimeException('Unexpected registration email verification schema.');
        if (!$legacy && (!$schema->hasColumn('registration_email_verifications','tracking_policy_id') || !$schema->hasColumn('registration_email_verifications','tracking_acknowledged_at'))) throw new RuntimeException('Tracking privacy schema missing.');
        if (!$legacy && !$schema->hasColumn('registration_email_verifications','participant_id')) throw new RuntimeException('Shared evaluation email schema missing.');
        foreach (['bulk_verification_required','bulk_email_verified_at','bulk_email_token_hash'] as $column) {
            if ($schema->hasColumn('participants',$column) === $legacy) throw new RuntimeException('Unexpected bulk member verification schema.');
        }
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
        foreach (['qr_one_active_registration' => $legacy, 'qr_one_active_group' => !$legacy, 'qr_one_active_person' => !$legacy, 'snack_one_active_slot_checkpoint' => false, 'comp_one_pending_amendment' => !$legacy] as $name => $expected) {
            $index = $db->selectOne('SELECT to_regclass(?)::text AS index_name', ['public.'.$name]);
            if (($index->index_name !== null) !== $expected) {
                throw new RuntimeException('Unexpected active QR index inventory: '.$name);
            }
        }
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
