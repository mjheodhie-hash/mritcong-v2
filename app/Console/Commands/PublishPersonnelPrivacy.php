<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class PublishPersonnelPrivacy extends Command
{
    protected $signature = 'mritcong:privacy:publish {file : Approved UTF-8 plain text notice} {--database-user=} {--apply : Publish after explicit confirmation}';
    protected $description = 'Preview or publish an organizer-approved global personnel privacy notice';

    public function handle(): int
    {
        if (! app()->environment('local') || DB::connection()->getDriverName() !== 'pgsql'
            || ! $this->option('database-user') || $this->option('database-user') !== DB::connection()->getConfig('username')) {
            $this->error('Local environment and expected PostgreSQL connection required.');
            return self::FAILURE;
        }
        $file = $this->argument('file');
        if (! is_file($file) || ! is_readable($file) || filesize($file) > 131072) {
            $this->error('An approved readable notice file of at most 128 KiB is required.');
            return self::FAILURE;
        }
        $content = file_get_contents($file);
        if ($content === false || ! mb_check_encoding($content, 'UTF-8')) {
            $this->error('The notice must be UTF-8 text.');
            return self::FAILURE;
        }
        $content = trim(preg_replace('/^\xEF\xBB\xBF/', '', str_replace(["\r\n", "\r"], "\n", $content)));
        if (mb_strlen($content) < 100 || str_contains($content, "\0") || preg_match('/\[(?:CONFIRM|INSERT|TODO|TBD)[^\]]*\]/i', $content)) {
            $this->error('Notice is incomplete or contains unresolved placeholders.');
            return self::FAILURE;
        }
        $hash = hash('sha256', $content);
        $this->line($content);
        $this->newLine();
        $this->info('SHA-256: '.$hash);
        if (! $this->option('apply')) {
            $this->info('Preview only. No database records changed.');
            return self::SUCCESS;
        }
        if (! $this->input->isInteractive() || ! $this->confirm('Has the authorized organizer/privacy officer approved this exact notice for publication?', false)) {
            $this->warn('Publication cancelled.');
            return self::FAILURE;
        }
        try {
            $version = DB::transaction(function () use ($content, $hash) {
                DB::statement('LOCK TABLE privacy_policies IN SHARE ROW EXCLUSIVE MODE');
                if (app(\App\Services\RegistrationPrivacy::class)->allAudiences()) {
                    throw new \RuntimeException('Publish the unified MRITCONG Privacy Notice through the administrator interface.');
                }
                $admin = DB::table('users')->where('account_type', 'super_admin')->where('is_active', true)->lockForUpdate()->first();
                if (! $admin) {
                    throw new \RuntimeException('No active administrator.');
                }
                $scope = DB::table('privacy_policies')->whereNull('congress_edition_id')->where('audience', 'personnel');
                $current = (clone $scope)->where('status', 'published')->first();
                if ($current && hash_equals($current->content_hash, $hash) && $current->content === $content) {
                    return (int) $current->version;
                }
                $version = (int) (clone $scope)->max('version') + 1;
                $now = now();
                (clone $scope)->where('status', 'published')->update(['status' => 'retired', 'retired_at' => $now, 'updated_at' => $now]);
                $policyId = DB::table('privacy_policies')->insertGetId([
                    'congress_edition_id' => null, 'audience' => 'personnel', 'version' => $version,
                    'title' => 'Personnel Privacy Notice', 'content' => $content, 'content_hash' => $hash,
                    'status' => 'published', 'created_by' => $admin->id, 'published_by' => $admin->id,
                    'published_at' => $now, 'created_at' => $now, 'updated_at' => $now,
                ]);
                DB::table('audit_logs')->insert([
                    'public_id' => (string) Str::uuid(), 'actor_type' => 'system', 'module' => 'privacy',
                    'action' => 'personnel.privacy_published', 'subject_type' => 'privacy_policy', 'subject_id' => (string) $policyId,
                    'result' => 'success', 'metadata' => json_encode(['source' => 'artisan', 'attributed_admin_id' => $admin->id, 'version' => $version, 'content_hash' => $hash], JSON_THROW_ON_ERROR),
                    'occurred_at' => $now,
                ]);
                return $version;
            });
        } catch (Throwable $exception) {
            $this->error('Publication failed: '.get_class($exception));
            return self::FAILURE;
        }
        $this->info('Published personnel policy version: '.$version);
        $this->info('No acknowledgments or emails were generated.');
        return self::SUCCESS;
    }
}
