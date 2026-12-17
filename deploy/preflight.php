<?php
// Read-only startup verification. Do not print exceptions or credentials.
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use App\Services\HostedStartupConfiguration;
use App\Services\DeliveryTransport;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
function stopDeployment(string $reason): never {
    fwrite(STDERR, "Startup blocked: {$reason}\n");
    exit(1);
}
try {
    $app->make(Kernel::class)->bootstrap();
    $configurationOnly = false;
    $expectedMode = null;
    foreach (array_slice($argv, 1) as $argument) {
        if ($argument === '--configuration-only' && !$configurationOnly) {
            $configurationOnly = true;
        } elseif (in_array($argument, ['--expect-mail=enabled', '--expect-mail=disabled'], true) && $expectedMode === null) {
            $expectedMode = substr($argument, strlen('--expect-mail='));
        } else {
            stopDeployment('unknown or repeated preflight argument');
        }
    }
    $environment = [];
    foreach (['BREVO_API_KEY', 'MRITCONG_MAIL_NOT_BEFORE'] as $name) {
        $value = getenv($name);
        $environment[$name] = $value === false ? null : $value;
    }
    $result = HostedStartupConfiguration::inspect(
        static fn (string $key): mixed => config($key),
        now()->timestamp,
        in_array('argon2id', password_algos(), true),
        $expectedMode,
        $environment,
    );
    $result['checks']['Laravel runtime environment must be production'] = app()->isProduction();
    $mail = $result['mode'] === 'enabled';
    if ($mail) {
        // Keep the existing application transport guard as an independent final check.
        $result['checks']['Operational delivery transport must be ready'] = DeliveryTransport::configured();
    }
    fwrite(STDOUT, 'Resolved email mode (before validation): '.$result['mode'].PHP_EOL);
    $failures = 0;
    foreach ($result['checks'] as $description => $passed) {
        if (!$passed) {
            fwrite(STDERR, '[FAIL] '.$description.PHP_EOL);
            ++$failures;
        } elseif ($configurationOnly) {
            fwrite(STDOUT, '[PASS] '.$description.PHP_EOL);
        }
    }
    if ($failures) stopDeployment('configuration validation failed ('.$failures.' checks); review the named settings privately');
    fwrite(STDOUT, ($mail ? 'Email configuration ready; provider authorization and delivery not yet verified.' : 'Email disabled; no hosted mail worker required.').PHP_EOL);
    fwrite(STDOUT, 'Configuration validation passed; no provider request made.'.PHP_EOL);
    if ($configurationOnly) exit(0);
    // Resolve the actual key without displaying it; invalid key lengths fail closed.
    app('encrypter');
    $disk = Storage::disk('local');
    $summary = DB::transaction(function () use ($disk, $mail) {
        DB::statement('SET TRANSACTION READ ONLY');
        $expected = array_map(fn ($f) => basename($f, '.php'), glob(database_path('migrations/*.php')));
        $actual = DB::table('migrations')->pluck('migration')->all();
        sort($expected); sort($actual);
        if ($expected !== $actual) stopDeployment('database migration history does not match this release; inspect before migrating');
        $schema = DB::connection('pgsql')->getSchemaBuilder();
        if (!$schema->hasTable('competition_amendments') || $schema->hasTable('snack_claims') || $schema->hasColumn('attendance_scan_requests','checkpoint') || !$schema->hasColumn('participants','bulk_verification_required') || !$schema->hasColumn('participants','bulk_email_verified_at') || !$schema->hasColumn('participants','bulk_email_token_hash')) {
            stopDeployment('attendance-only, competition amendment or bulk verification schema does not match this release');
        }
        foreach (['competition_attendee_identities','email_attachments','job_batches','evaluation_access_extensions'] as $table) {
            if ($schema->hasTable($table)) stopDeployment('retired table remains after consolidation');
        }
        foreach (['attendee_identity_id','identity_linked_at','legacy_competition_identity_id','legacy_competition_code'] as $column) {
            if (!$schema->hasColumn('competition_members',$column)) stopDeployment('consolidated identity schema missing');
        }
        if (DB::table('pg_catalog.pg_tables')->where('schemaname','public')->count() !== 55) stopDeployment('unexpected public table inventory');
        if ($schema->hasColumn('evaluation_submissions','evaluation_access_extension_id') || $schema->hasColumn('competition_versions','entry_capacity')) stopDeployment('retired columns remain');
        $admins = DB::table('users')->where('account_type', 'super_admin')->where('is_active', true)->whereNotNull('email_verified_at')->count();
        if ($admins !== 1 || !app(\App\Services\PersonnelPrivacy::class)->current()) stopDeployment('verified active administrator or valid published personnel privacy notice missing');
        if ($mail) {
            $privacy = app(\App\Services\RegistrationPrivacy::class);
            if (!$privacy->valid($privacy->unified())) stopDeployment('publish the approved unified registration privacy policy before enabling email');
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
