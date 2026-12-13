<?php
// Explicit, additive 20 -> 26 release migration. Never wipe, seed or reset data.
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
try {
    $kernel = $app->make(Kernel::class);
    $kernel->bootstrap();
    $args = array_slice($argv, 1);
    if ($args !== [] && $args !== ['--apply','--backup-confirmed']) throw new RuntimeException('Use no arguments for plan, or --apply --backup-confirmed after verified backup.');
    $apply = $args !== [];
    $db = config('database.connections.pgsql');
    if (config('database.default') !== 'pgsql' || !empty($db['url']) || config('queue.default') !== 'database') throw new RuntimeException('Explicit PostgreSQL variables and database queue required.');
    if (app()->isProduction()) {
        if (config('app.debug') || !config('session.secure') || !preg_match('/\A[a-zA-Z0-9.-]+\.pooler\.supabase\.com\z/D',(string)$db['host']) || (string)$db['port'] !== '5432' || $db['database'] !== 'postgres' || $db['sslmode'] !== 'verify-full' || config('mail.default') !== 'array') throw new RuntimeException('Unsafe production configuration.');
        if ($apply && (getenv('MRITCONG_PUBLIC_ACCESS') !== 'false' || filled(config('mail.operational.not_before')) || filled(config('mail.mailers.resend.key')) || config('mritcong-delivery.enabled') || config('mritcong-invitations.enabled'))) throw new RuntimeException('Restrict access and stop live mail before schema upgrade.');
    } elseif (app()->environment('local')) {
        if (!in_array($db['host'],['127.0.0.1','localhost'],true) || !preg_match('/\Amritcong(?:_dev|_local)?\z/D',(string)$db['database']) || config('mail.default') === 'resend') throw new RuntimeException('Expected ordinary local MRITCONG database, not demo, test or hosted database.');
    } else throw new RuntimeException('Unexpected application environment.');
    $conn=DB::connection('pgsql');
    $identity=$conn->selectOne('select current_database() as name, current_user as owner, host(inet_server_addr()) as host');
    if ($identity->name !== $db['database']) throw new RuntimeException('Database identity mismatch.');
    if (app()->environment('local') && !in_array($identity->host,['127.0.0.1','::1'],true)) throw new RuntimeException('Local database is not on loopback.');
    $expected=array_map(fn($f)=>basename($f,'.php'),glob(database_path('migrations/*.php')));sort($expected);
    $pendingNames=['2026_12_11_030000_allow_personal_bulk_qr_credentials','2026_12_11_040000_add_tracking_email_verification','2026_12_11_050000_add_structured_attendee_details','2026_12_13_030000_add_automatic_registration_availability','2026_12_13_040000_create_attendee_identities','2026_12_13_120000_create_snack_claims'];
    if(count($expected)!==26 || array_slice($expected,20)!==$pendingNames) throw new RuntimeException('Unexpected source migration inventory.');
    $run=function()use($conn,$expected,$pendingNames,$apply,$kernel){
        if($apply)$conn->statement('SELECT pg_advisory_xact_lock(260613, 26)');
        else $conn->statement('SET TRANSACTION READ ONLY');
        $actual=$conn->table('migrations')->orderBy('migration')->pluck('migration')->all();
        if($actual===$expected){echo "All 26 migrations already applied.\n";return;}
        if($actual!==array_slice($expected,0,20))throw new RuntimeException('Expected exact original 20 migration history; partial or unknown state requires review.');
        echo "Matched original 20 migrations. Six additive migrations pending:\n".implode("\n",$pendingNames)."\n";
        if(!$apply){echo "Read-only plan complete. No schema or records changed.\n";return;}
        if($kernel->call('migrate',['--database'=>'pgsql','--force'=>true])!==0)throw new RuntimeException('Migration command failed.');
        if($conn->table('migrations')->orderBy('migration')->pluck('migration')->all()!==$expected)throw new RuntimeException('Migration inventory differs after upgrade.');
        foreach(['attendee_identities','competition_attendee_identities','snack_claims'] as $table)if(!$conn->getSchemaBuilder()->hasTable($table))throw new RuntimeException('Required table missing after upgrade.');
        echo "All 26 migrations applied and inventory checked.\n";
    };
    $conn->transaction($run);
} catch(Throwable $e) {
    // Avoid printing connection secrets, SQL, private record contents or exceptions from driver.
    fwrite(STDERR,"Release migration blocked. Check exact migration history, environment, backup and private database logs. Do not reset the database.\n");
    exit(1);
}
