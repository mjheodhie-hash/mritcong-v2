<?php

namespace Tests\Integration;

use Illuminate\Foundation\Application;
use RuntimeException;

final class SchemaState
{
    public static function tables(Application $app): array
    {
        $db = $app->make('db')->connection('pgsql');
        Safety::identity($db->getPdo());
        return $db->table('pg_catalog.pg_tables')->where('schemaname', 'public')->orderBy('tablename')->pluck('tablename')->all();
    }

    public static function expectedMigrations(): array
    {
        $files = glob(dirname(__DIR__, 2).'/database/migrations/*.php');
        $names = array_map(fn ($file) => basename($file, '.php'), $files ?: []);
        sort($names);
        if (count($names) !== 13) {
            throw new RuntimeException('Unexpected migration inventory for A7.3.');
        }
        return $names;
    }

    public static function check(Application $app): array
    {
        $db = $app->make('db')->connection('pgsql');
        $tables = self::tables($app);
        $required = ['migrations', 'users', 'sessions', 'congress_editions', 'edition_settings', 'institutions', 'edition_institutions', 'edition_schedule_items', 'edition_payment_methods', 'edition_memberships', 'committee_invitations', 'privacy_policies', 'privacy_acknowledgments', 'audit_logs', 'email_messages', 'email_delivery_attempts', 'jobs'];
        if (array_diff($required, $tables) || !$db->getSchemaBuilder()->hasColumn('users', 'session_generation')) {
            throw new RuntimeException('Required integration tables or session-generation column missing.');
        }
        if ($db->table('migrations')->orderBy('migration')->pluck('migration')->all() !== self::expectedMigrations()) {
            throw new RuntimeException('Migration inventory differs from this checkpoint.');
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
        return ['migrations' => count(self::expectedMigrations()), 'public_tables' => count($tables), 'application_tables_with_rows' => 0, 'session_generation_column' => true];
    }
}
