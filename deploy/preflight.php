<?php
// Read-only startup verification. Do not print exceptions or credentials.
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use App\Services\QaMailPolicy;
use App\Services\DeliveryTransport;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
function stopDeployment(string $reason): never {
    fwrite(STDERR, "Startup blocked: {$reason}\n");
    exit(1);
}
try {
    $app->make(Kernel::class)->bootstrap();
    if (!app()->isProduction() || config('app.debug') || !config('session.secure') || config('database.default') !== 'pgsql' || config('mail.default') !== 'array') {
        stopDeployment('unsafe application configuration');
    }
    if (config('session.driver') !== 'database' || config('queue.default') !== 'database' || config('cache.default') !== 'database') {
        stopDeployment('use the database session, queue and cache stores');
    }
    $qa = config('mail.qa.enabled');
    if ($qa !== true && $qa !== false) stopDeployment('invalid QA mail switch');
    if ($qa) {
        if (!DeliveryTransport::configured() || config('mritcong-delivery.enabled') !== true
            || config('mritcong-invitations.enabled') !== true
            || (int) config('queue.connections.database.retry_after') <= 60
            || !in_array(config('queue.connections.database.connection'), [null, 'pgsql'], true)
            || config('queue.connections.database.table') !== 'jobs'
            || config('hashing.driver') !== 'argon2id' || !in_array('argon2id', password_algos(), true)) {
            stopDeployment('invalid restricted QA mail or queue configuration');
        }
    } elseif (config('mritcong-delivery.enabled') !== false || config('mritcong-invitations.enabled') !== false) {
        stopDeployment('live mail must stay disabled outside QA');
    }
    // Resolve the actual key without displaying it; invalid key lengths fail closed.
    app('encrypter');
    $disk = Storage::disk('local');
    $summary = DB::transaction(function () use ($disk, $qa) {
        DB::statement('SET TRANSACTION READ ONLY');
        $expected = array_map(fn ($f) => basename($f, '.php'), glob(database_path('migrations/*.php')));
        $actual = DB::table('migrations')->pluck('migration')->all();
        sort($expected); sort($actual);
        if ($expected !== $actual) stopDeployment('database migration history does not match this release; inspect before migrating');
        $admins = DB::table('users')->where('account_type', 'super_admin')->where('is_active', true)->whereNotNull('email_verified_at')->count();
        if ($admins !== 1 || !app(\App\Services\PersonnelPrivacy::class)->current()) stopDeployment('verified active administrator or valid published personnel privacy notice missing');
        if ($qa && !QaMailPolicy::current()->allowsEdition(DB::table('congress_editions')->where('status','published')->where('is_current',true)->first())) {
            stopDeployment('designated QA congress must be the published current edition');
        }
        $paths = 0; $missing = 0;
        foreach ([['registration_files','storage_path'],['competition_submissions','storage_path'],['certificate_templates','artwork_path'],['certificates','storage_path'],['edition_payment_methods','payment_qr_path']] as [$table,$column]) {
            foreach (DB::table($table)->whereNotNull($column)->select($column)->cursor() as $row) {
                $path = $row->$column; ++$paths;
                if (!is_string($path) || !$disk->exists($path)) ++$missing;
            }
        }
        if ($missing) stopDeployment('private files referenced by the database are missing on the attached volume; transfer the private files securely before proceeding');
        return ['migrations'=>count($actual), 'private_references'=>$paths, 'active_verified_administrators'=>$admins, 'queued_jobs'=>DB::table('jobs')->count()];
    });
    fwrite(STDOUT, 'Read-only hosted preflight passed: '.json_encode($summary, JSON_THROW_ON_ERROR).PHP_EOL);
} catch (Throwable) {
    stopDeployment('database, TLS, storage or application verification failed; check settings privately');
}
