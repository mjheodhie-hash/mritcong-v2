<?php
// Explicit 28 or 29 -> 30: bulk verification and database consolidation.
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
    $pendingNames=['2026_12_17_200000_add_bulk_member_verification','2026_12_18_000000_consolidate_retired_tables'];
    if(count($expected)!==30 || array_slice($expected,28)!==$pendingNames) throw new RuntimeException('Unexpected source migration inventory.');
    $validateSchema=function(int $phase)use($conn){
        $schema=$conn->getSchemaBuilder();
        if (!$schema->hasTable('competition_amendments') || $schema->hasTable('snack_claims') || $schema->hasColumn('attendance_scan_requests','checkpoint')) throw new RuntimeException('Unexpected attendance schema.');
        foreach (['bulk_email_token_hash','bulk_email_verified_at','bulk_verification_required'] as $column) {
            if ($schema->hasColumn('participants',$column) !== ($phase>=29)) throw new RuntimeException('Unexpected bulk verification schema.');
        }
        foreach (['competition_attendee_identities','email_attachments','job_batches','evaluation_access_extensions'] as $table) {
            if ($schema->hasTable($table) !== ($phase<30)) throw new RuntimeException('Unexpected retired table inventory.');
        }
        foreach (['attendee_identity_id','identity_linked_at','legacy_competition_identity_id','legacy_competition_code'] as $column) {
            if ($schema->hasColumn('competition_members',$column) !== ($phase>=30)) throw new RuntimeException('Unexpected competition identity schema.');
        }
        if ($schema->hasColumn('evaluation_submissions','evaluation_access_extension_id') !== ($phase<30) || $schema->hasColumn('competition_versions','entry_capacity') !== ($phase<30)) throw new RuntimeException('Unexpected retired column inventory.');
        if ($conn->table('pg_catalog.pg_tables')->where('schemaname','public')->count() !== ($phase===30?55:59)) throw new RuntimeException('Unexpected public table inventory.');
    };
    $run=function()use($conn,$expected,$apply,$kernel,$validateSchema){
        if($apply){
            $conn->statement("SET LOCAL lock_timeout = '5s'");
            $conn->statement('SELECT pg_advisory_xact_lock(260613, 27)');
        } else $conn->statement('SET TRANSACTION READ ONLY');
        $actual=$conn->table('migrations')->orderBy('migration')->pluck('migration')->all();
        $phase=count($actual);
        if(!in_array($phase,[28,29,30],true) || $actual!==array_slice($expected,0,$phase)) throw new RuntimeException('Expected exact Phase 24, 25 or 26 migration history.');
        $validateSchema($phase);
        if($phase===30){echo "All 30 migrations already applied.\n";return;}
        echo "Matched exact {$phase} migrations. Pending:\n".implode("\n",array_slice($expected,$phase))."\n";
        if ($conn->table('job_batches')->exists() || $conn->table('email_attachments')->exists()) throw new RuntimeException('Retired tables contain records; review before consolidation.');
        if ($conn->table('evaluation_access_extensions')->exists() || $conn->table('evaluation_submissions')->whereNotNull('evaluation_access_extension_id')->exists()) throw new RuntimeException('Retired evaluation extensions contain records; review before consolidation.');
        if(!$apply){echo "Read-only plan complete. No schema or records changed.\n";return;}
        if(app()->isProduction() && ($conn->table('jobs')->exists() ||
            $conn->table('email_messages')->whereIn('status',['pending','sending','retry_wait','uncertain'])->exists() ||
            $conn->table('users')->where('account_type','super_admin')->where('is_active',true)->whereNotNull('email_verified_at')->count() !== 1)) {
            throw new RuntimeException('Production queue or administrator guard failed.');
        }
        if($kernel->call('migrate',['--database'=>'pgsql','--force'=>true])!==0)throw new RuntimeException('Migration command failed.');
        if($conn->table('migrations')->orderBy('migration')->pluck('migration')->all()!==$expected)throw new RuntimeException('Migration inventory differs after upgrade.');
        $validateSchema(30);
        echo "All 30 migrations applied; 55 public tables verified.\n";
    };
    $conn->transaction($run);
} catch(Throwable $e) {
    // Avoid printing connection secrets, SQL, private record contents or exceptions from driver.
    fwrite(STDERR,"Release migration blocked. Check exact migration history, environment, backup and private database logs. Do not reset the database.\n");
    exit(1);
}
