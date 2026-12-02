<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

try {
    $expected = $argv[1] ?? '';
    $mode = $argv[2] ?? '--preview';
    if (!in_array($mode, ['--preview', '--apply', '--verify'], true) || $expected === '') {
        throw new RuntimeException('Usage: php scripts/initialize-mritcong.php postgres.NEW_PROJECT_REF --preview|--apply|--verify');
    }
    if (! $app->environment('local') || config('database.default') !== 'pgsql'
        || config('database.connections.pgsql.username') !== $expected
        || $expected !== 'postgres.uhzmfolpdkwldjgfwgkn'
        || config('database.connections.pgsql.host') !== 'aws-1-ap-southeast-1.pooler.supabase.com'
        || DB::selectOne('select current_database() as name')->name !== 'postgres') {
        throw new RuntimeException('Connection guard failed. No records changed.');
    }
    $data = json_decode(file_get_contents(__DIR__.'/mritcong-initial-configuration.json'), true, 512, JSON_THROW_ON_ERROR);
    if (count($data['institutions']) !== 21 || count(array_unique($data['institutions'])) !== 21) {
        throw new RuntimeException('Institution manifest invalid.');
    }
    $edition = $data['edition'];
    $operational = ['users','committee_invitations','privacy_acknowledgments','registrations','participants','payment_claims','payment_transactions','payment_allocations','qr_credentials','attendance_records','competition_registrations','evaluation_submissions','certificates','email_messages','jobs'];
    $counts = [];
    foreach ($operational as $table) {
        $counts[$table] = DB::table('public.'.$table)->count();
    }
    if (array_sum($counts) !== 0) {
        throw new RuntimeException('Initial configuration requires an empty operational database. No records changed.');
    }
    $inspect = function () use ($data, $edition): array {
        $existing = DB::table('public.congress_editions')->where('edition_number', 8)->orWhere('slug', $edition['slug'])->get();
        if ($existing->count() > 1) {
            throw new RuntimeException('Conflicting historical edition records.');
        }
        if ($row = $existing->first()) {
            foreach ($edition as $key => $value) {
                $actual = $row->{$key};
                if ($key === 'is_current') {
                    $actual = in_array($actual, [true, 1, '1', 't', 'true'], true);
                } elseif (is_int($value)) {
                    $actual = (int) $actual;
                }
                if ($actual !== $value) {
                    throw new RuntimeException('Existing edition differs on '.$key.'. No overwrite allowed.');
                }
            }
        }
        $names = DB::table('public.institutions')->pluck('name')->all();
        foreach ($data['institutions'] as $name) {
            foreach ($names as $existingName) {
                if (strcasecmp(trim($existingName), $name) === 0 && $existingName !== $name) {
                    throw new RuntimeException('Institution spelling conflict: '.$name);
                }
            }
        }
        return [array_values(array_diff($data['institutions'], $names)), $existing->isEmpty()];
    };
    [$missing, $editionMissing] = $inspect();
    echo 'Mode: '.$mode.PHP_EOL;
    echo 'Verified source institution names: 21'.PHP_EOL;
    echo 'Missing institutions: '.count($missing).PHP_EOL;
    echo 'Archived edition missing: '.($editionMissing ? 'yes' : 'no').PHP_EOL;
    foreach ($missing as $name) { echo '  '.$name.PHP_EOL; }
    if ($mode === '--apply') {
        DB::transaction(function () use ($inspect, $edition) {
            // Prevent simultaneous executions of this initializer.
            DB::selectOne('SELECT pg_advisory_xact_lock(2152026)');
            [$missing, $editionMissing] = $inspect();
            $now = now();
            foreach ($missing as $name) {
                DB::table('public.institutions')->insert(['name'=>$name, 'is_active'=>true, 'created_at'=>$now, 'updated_at'=>$now]);
            }
            if ($editionMissing) {
                DB::table('public.congress_editions')->insert($edition + ['archived_at'=>$now, 'created_at'=>$now, 'updated_at'=>$now]);
            }
        });
        echo 'Configuration transaction committed.'.PHP_EOL;
        [$missing, $editionMissing] = $inspect();
    }
    if ($mode !== '--preview' && (count($missing) !== 0 || $editionMissing)) {
        throw new RuntimeException('Configuration verification incomplete.');
    }
    echo 'Verified institutions present: '.(21-count($missing)).'/21'.PHP_EOL;
    echo 'Archived edition present: '.($editionMissing ? 'no' : 'yes').PHP_EOL;
    echo 'Operational record counts:'.PHP_EOL;
    foreach ($operational as $table) {
        $count = DB::table('public.'.$table)->count();
        echo '  '.$table.': '.$count.PHP_EOL;
        if ($count !== 0) { throw new RuntimeException('Unexpected operational records: '.$table); }
    }
    echo 'Current editions: '.DB::table('public.congress_editions')->where('is_current',true)->count().PHP_EOL;
    echo 'Public tables: '.DB::table('pg_tables')->where('schemaname','public')->count().PHP_EOL;
    echo 'No emails dispatched.'.PHP_EOL;
    echo 'Errors: 0'.PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, '[FAIL] '.$e->getMessage().PHP_EOL);
    exit(1);
}
