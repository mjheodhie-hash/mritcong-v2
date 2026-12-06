<?php
// Explicit one-time release operation, never invoked by start.sh.
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
try {
    $app->make(Kernel::class)->bootstrap();
    $db = config('database.connections.pgsql');
    if (!app()->isProduction() || config('app.debug') || config('database.default') !== 'pgsql'
        || !preg_match('/\A[a-zA-Z0-9.-]+\.pooler\.supabase\.com\z/', (string) ($db['host'] ?? ''))
        || (string) ($db['port'] ?? '') !== '5432' || ($db['database'] ?? null) !== 'postgres'
        || ($db['sslmode'] ?? null) !== 'verify-full' || !empty($db['url'])
        || config('mail.default') !== 'array' || (config('mail.qa.enabled') ? (!\App\Services\DeliveryTransport::configured() || !\App\Services\QaMailPolicy::currentEditionAllowed() || !config('mritcong-delivery.enabled') || !config('mritcong-invitations.enabled')) : (config('mritcong-delivery.enabled') || config('mritcong-invitations.enabled')))) {
        throw new RuntimeException('Unsafe release configuration.');
    }
    $name = '2026_12_06_120000_add_shared_evaluation_email_access';
    $expected = array_map(fn ($file) => basename($file,'.php'),glob(database_path('migrations/*.php')));
    sort($expected);
    $legacy = array_values(array_diff($expected,[$name]));
    $actual = DB::table('migrations')->orderBy('migration')->pluck('migration')->all();
    if (count($expected) !== 20 || !in_array($name,$expected,true)) throw new RuntimeException('Unexpected release inventory.');
    if ($actual === $expected) {
        if (!DB::getSchemaBuilder()->hasColumn('registration_email_verifications','participant_id')) throw new RuntimeException('Unexpected certificate delivery verification schema.');
        if (!DB::getSchemaBuilder()->hasColumn('congress_editions','congress_date') || DB::getSchemaBuilder()->hasColumn('congress_editions','start_date') || DB::getSchemaBuilder()->hasColumn('edition_settings','attendance_opens_at')) throw new RuntimeException('Unexpected existing schema.');
        echo "Shared evaluation email access migration already applied.\n";
        exit(0);
    }
    if ($actual !== $legacy || count($legacy) !== 19) throw new RuntimeException('Unexpected migration history.');
    if ($app->make(Kernel::class)->call('migrate',['--database'=>'pgsql','--path'=>'database/migrations/'.$name.'.php','--force'=>true]) !== 0) throw new RuntimeException('Migration failed.');
    if (!DB::getSchemaBuilder()->hasColumn('registration_email_verifications','participant_id') || DB::table('migrations')->orderBy('migration')->pluck('migration')->all() !== $expected) throw new RuntimeException('Unexpected migration result.');
    echo "Shared evaluation email access migration applied; migration inventory verified (20).\n";
} catch (Throwable) {
    fwrite(STDERR,"Shared evaluation email access migration blocked. Verify backup, restricted delivery, database TLS and migration inventory privately. Do not reset or force deployment.\n");
    exit(1);
}
