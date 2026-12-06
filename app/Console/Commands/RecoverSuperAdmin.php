<?php

namespace App\Console\Commands;

use App\Services\PersonnelManagement;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

final class RecoverSuperAdmin extends Command
{
    protected $signature = 'mritcong:admin:recover-password {--database-user= : Expected PostgreSQL session user} {--database-name= : Expected PostgreSQL database}';
    protected $description = 'Recover the existing active administrator password from an authorized interactive server console';

    public function handle(): int
    {
        if (!app()->environment(['local','production']) || !$this->input->isInteractive() || DB::connection()->getDriverName() !== 'pgsql') {
            $this->error('An authorized interactive local or production PostgreSQL console is required.');
            return self::FAILURE;
        }
        try {
            $connection = DB::selectOne('select current_database() as database_name, session_user as database_user');
            if (!$this->option('database-user') || !$this->option('database-name') || $connection->database_user !== $this->option('database-user') || $connection->database_name !== $this->option('database-name')) {
                $this->error('Database identity mismatch. Nothing changed.');
                return self::FAILURE;
            }
            $admin = DB::table('users')->where('account_type','super_admin')->where('is_active',true)->sole();
            if (!$admin->email_verified_at) { $this->error('The active administrator must already have a verified email.'); return self::FAILURE; }
            $this->info('Environment: '.app()->environment().'; database: '.$connection->database_name.'; active administrator ID: '.$admin->id);
            if (trim((string)$this->ask('Confirm the existing administrator email address')) !== $admin->email) { $this->error('Account identity mismatch.'); return self::FAILURE; }
            $reason = trim((string)$this->ask('Enter the authorized recovery reason or incident reference (no secrets)'));
            if (!$this->confirm('I am authorized by the organizer to reset this account and revoke existing sessions. Continue?', false)) return self::FAILURE;
            $password = $this->secret('New password (at least 12 characters, mixed case, number and symbol)',false);
            $confirmation = $this->secret('Confirm new password',false);
            if (!is_string($password) || $password !== $confirmation) { $this->error('Passwords do not match.'); return self::FAILURE; }
            app(PersonnelManagement::class)->recoverAdministratorPassword((int)$admin->id,(int)$admin->session_generation,$admin->email,$password,$reason);
            unset($password,$confirmation);
            $this->info('Password changed. Existing sessions and reset tokens revoked. Email, MFA and account roles remain unchanged.');
            return self::SUCCESS;
        } catch (Throwable) {
            $this->error('Recovery did not complete. Check the selected database, account state, password policy and authorization before retrying.');
            return self::FAILURE;
        }
    }
}
