<?php
// Explicit 28 -> 29 release: durable bulk member verification.
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/release-intent.php';
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
try {
    $kernel = $app->make(Kernel::class);
    $kernel->bootstrap();
    $args = array_slice($argv, 1);
    $intent = mritcongReleaseIntent($args, app()->environment(), getenv('MRITCONG_RELEASE_MIGRATION'));
    $apply = $intent !== 'plan';
    $db = config('database.connections.pgsql');
    if (config('database.default') !== 'pgsql' || !empty($db['url']) || config('queue.default') !== 'database') throw new RuntimeException('Explicit PostgreSQL variables and database queue required.');
    if (app()->isProduction()) {
        if (config('app.debug') || !config('session.secure') || !preg_match('/\A[a-zA-Z0-9.-]+\.pooler\.supabase\.com\z/D',(string)$db['host']) || (string)$db['port'] !== '5432' || $db['database'] !== 'postgres' || $db['sslmode'] !== 'verify-full' || config('mail.default') !== 'array') throw new RuntimeException('Unsafe production configuration.');
        if ($apply && (getenv('MRITCONG_PUBLIC_ACCESS') !== 'false' || filled(config('mail.operational.not_before')) || filled(config('mail.mailers.brevo.key')) || config('mritcong-delivery.enabled') || config('mritcong-invitations.enabled'))) throw new RuntimeException('Restrict access and stop live mail before schema upgrade.');
    } elseif (app()->environment('local')) {
        if (!in_array($db['host'],['127.0.0.1','localhost'],true) || !preg_match('/\Amritcong(?:_dev|_local)?\z/D',(string)$db['database']) || config('mail.default') !== 'array') throw new RuntimeException('Expected ordinary local MRITCONG database, not demo, test or hosted database.');
    } else throw new RuntimeException('Unexpected application environment.');
    if ($intent === 'no-backup') {
        echo "Owner accepted a project migration without a verified backup; recovery has NOT been verified.\n";
    }
    $conn=DB::connection('pgsql');
    $identity=$conn->selectOne('select current_database() as name, current_user as owner, host(inet_server_addr()) as host');
    if ($identity->name !== $db['database']) throw new RuntimeException('Database identity mismatch.');
    if (app()->environment('local') && !in_array($identity->host,['127.0.0.1','::1'],true)) throw new RuntimeException('Local database is not on loopback.');
    $expected=array_map(fn($f)=>basename($f,'.php'),glob(database_path('migrations/*.php')));sort($expected);
    $pendingNames=['2026_12_17_200000_add_bulk_member_verification'];
    if(count($expected)!==29 || array_slice($expected,28)!==$pendingNames) throw new RuntimeException('Unexpected source migration inventory.');
    $run=function()use($conn,$expected,$pendingNames,$apply,$kernel){
        if($apply){
            $conn->statement("SET LOCAL lock_timeout = '5s'");
            $conn->statement('SELECT pg_advisory_xact_lock(260613, 27)');
        } else $conn->statement('SET TRANSACTION READ ONLY');
        $actual=$conn->table('migrations')->orderBy('migration')->pluck('migration')->all();
        if($actual===$expected){if(!$conn->getSchemaBuilder()->hasTable('competition_amendments') || $conn->getSchemaBuilder()->hasTable('snack_claims') || $conn->getSchemaBuilder()->hasColumn('attendance_scan_requests','checkpoint') || !$conn->getSchemaBuilder()->hasColumn('participants','bulk_email_token_hash') || !$conn->getSchemaBuilder()->hasColumn('participants','bulk_email_verified_at') || !$conn->getSchemaBuilder()->hasColumn('participants','bulk_verification_required'))throw new RuntimeException('Migration ledger and amendment table disagree.');echo "All 29 migrations already applied.\n";return;}
        if($actual!==array_slice($expected,0,28))throw new RuntimeException('Expected exact 28 migration history; partial or unknown state requires review.');
        echo "Matched exact 28 migrations. One migration pending: bulk member verification:\n".implode("\n",$pendingNames)."\n";
        if ($conn->getSchemaBuilder()->hasTable('snack_claims') || $conn->getSchemaBuilder()->hasColumn('attendance_scan_requests','checkpoint') || !$conn->getSchemaBuilder()->hasTable('competition_amendments') || $conn->getSchemaBuilder()->hasColumn('participants','bulk_verification_required')) {
            throw new RuntimeException('Unexpected Phase 24 schema; no upgrade permitted.');
        }
        if(!$apply){echo "Read-only plan complete. No schema or records changed.\n";return;}
        if(app()->isProduction() && ($conn->table('jobs')->exists() ||
            $conn->table('email_messages')->whereIn('status',['pending','sending','retry_wait','uncertain'])->exists() ||
            $conn->table('users')->where('account_type','super_admin')->where('is_active',true)->whereNotNull('email_verified_at')->count() !== 1 ||
            $conn->getSchemaBuilder()->hasColumn('participants','bulk_verification_required'))) {
            throw new RuntimeException('Production queue, administrator or schema guard failed.');
        }
        if($kernel->call('migrate',['--database'=>'pgsql','--force'=>true])!==0)throw new RuntimeException('Migration command failed.');
        if($conn->table('migrations')->orderBy('migration')->pluck('migration')->all()!==$expected)throw new RuntimeException('Migration inventory differs after upgrade.');
        if(!$conn->getSchemaBuilder()->hasTable('competition_amendments') || $conn->getSchemaBuilder()->hasTable('snack_claims') || $conn->getSchemaBuilder()->hasColumn('attendance_scan_requests','checkpoint') || !$conn->getSchemaBuilder()->hasColumn('participants','bulk_email_token_hash') || !$conn->getSchemaBuilder()->hasColumn('participants','bulk_email_verified_at') || !$conn->getSchemaBuilder()->hasColumn('participants','bulk_verification_required'))throw new RuntimeException('Post-upgrade attendance-only or amendment schema mismatch.');
        echo "All 29 migrations applied and inventory checked.\n";
    };
    $conn->transaction($run);
} catch(Throwable $e) {
    // Avoid printing connection secrets, SQL, private record contents or exceptions from driver.
    fwrite(STDERR,"Release migration blocked. Check exact migration history, environment, backup and private database logs. Do not reset the database.\n");
    exit(1);
}
