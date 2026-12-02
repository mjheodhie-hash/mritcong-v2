<?php

namespace Tests\Integration;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use PDO;
use RuntimeException;
use Throwable;

final class Safety
{
    private const HOST = '127.0.0.1';
    private const PORT = 55432;
    private const DATABASE = 'mritcong_testing';
    private const USER = 'mritcong_tester';

    public static function preflight(): string
    {
        $root = dirname(__DIR__, 2);
        if (strcasecmp(basename($root), 'mritcong-v2-testing') !== 0
            || getenv('MRITCONG_INTEGRATION_RUNNER') !== '1'
            || getenv('APP_ENV') !== 'testing') {
            throw new RuntimeException('Use the guarded runner in the isolated testing worktree.');
        }
        if (file_exists($root.'/.env') || ! is_file($root.'/.env.testing')
            || hash_file('sha256', $root.'/.env.testing') !== hash_file('sha256', __DIR__.'/testing.env.example')) {
            throw new RuntimeException('Unexpected environment files. The integration template must be unchanged.');
        }
        if (file_exists($root.'/bootstrap/cache/config.php') || getenv('APP_CONFIG_CACHE') !== false) {
            throw new RuntimeException('Configuration cache is not allowed in this integration suite.');
        }
        if (! extension_loaded('pdo_pgsql') || ! is_string(getenv('DB_PASSWORD')) || getenv('DB_PASSWORD') === '') {
            throw new RuntimeException('PostgreSQL extension or prompted testing password is missing.');
        }
        return $root;
    }

    public static function boot(): Application
    {
        $root = self::preflight();
        $app = require $root.'/bootstrap/app.php';
        if ($app->configurationIsCached()) {
            throw new RuntimeException('Refusing cached application configuration.');
        }
        // Runs after config loading, before provider registration and boot.
        $app->afterBootstrapping(LoadConfiguration::class, static function (Application $app): void {
            $config = $app['config'];
            $db = $config->get('database.connections.pgsql');
            if ($config->get('app.env') !== 'testing' || $config->get('database.default') !== 'pgsql'
                || ! is_array($db) || ($db['driver'] ?? null) !== 'pgsql'
                || ($db['host'] ?? null) !== self::HOST || (string) ($db['port'] ?? '') !== (string) self::PORT
                || ($db['database'] ?? null) !== self::DATABASE || ($db['username'] ?? null) !== self::USER
                || ! empty($db['url']) || ! empty($db['read']) || ! empty($db['write'])
                || ($db['sslmode'] ?? null) !== 'disable' || ($db['search_path'] ?? null) !== 'public'
                || ($db['password'] ?? null) !== getenv('DB_PASSWORD')) {
                throw new RuntimeException('Refusing unexpected database configuration.');
            }
            if ($config->get('mail.default') !== 'array' || $config->get('mail.mailers.array.transport') !== 'array'
                || $config->get('queue.default') !== 'database' || $config->get('session.driver') !== 'database'
                || $config->get('cache.default') !== 'array' || $config->get('mritcong-invitations.enabled') !== false) {
                throw new RuntimeException('Unexpected integration mail, queue, session, cache or invitation configuration.');
            }
            // Remove alternate database/mail/queue/cloud storage configurations for this process only.
            $config->set('database.connections', ['pgsql' => $db]);
            $config->set('mail.mailers', ['array' => $config->get('mail.mailers.array')]);
            $config->set('queue.connections', [
                'database' => array_replace($config->get('queue.connections.database'), ['connection' => 'pgsql']),
                'sync' => $config->get('queue.connections.sync'),
            ]);
            $config->set('queue.failed.database', 'pgsql');
            $config->set('queue.batching.database', 'pgsql');
            $config->set('session.connection', 'pgsql');
            $config->set('cache.stores', ['array' => $config->get('cache.stores.array')]);
            $config->set('filesystems.disks', ['local' => $config->get('filesystems.disks.local'), 'public' => $config->get('filesystems.disks.public')]);
            try {
                $pdo = new PDO('pgsql:host=127.0.0.1;port=55432;dbname=mritcong_testing;sslmode=disable', self::USER, $db['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
                self::identity($pdo);
            } catch (Throwable) {
                throw new RuntimeException('Local database identity/connection check failed before provider boot. Verify local password, server and privileges.');
            }
        });
        $app->make(Kernel::class)->bootstrap();
        self::identity($app->make('db')->connection('pgsql')->getPdo());
        return $app;
    }

    public static function identity(PDO $pdo): array
    {
        $row = $pdo->query("SELECT current_database() AS database_name, current_user AS database_user, session_user AS session_user_name, host(inet_server_addr()) AS server_address, inet_server_port() AS server_port, current_setting('server_version') AS server_version, CASE WHEN r.rolsuper OR r.rolcreatedb OR r.rolcreaterole OR r.rolreplication OR r.rolbypassrls THEN 1 ELSE 0 END AS elevated, CASE WHEN d.datdba = r.oid THEN 1 ELSE 0 END AS owner FROM pg_roles r CROSS JOIN pg_database d WHERE r.rolname = current_user AND d.datname = current_database()")->fetch(PDO::FETCH_ASSOC);
        if (! is_array($row) || $row['database_name'] !== self::DATABASE || $row['database_user'] !== self::USER
            || $row['session_user_name'] !== self::USER || $row['server_address'] !== self::HOST
            || (int) $row['server_port'] !== self::PORT || (int) $row['elevated'] !== 0 || (int) $row['owner'] !== 1) {
            throw new RuntimeException('Unexpected PostgreSQL server identity or privileges.');
        }
        return $row;
    }
}
