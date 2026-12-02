<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Throwable;

class CreateSuperAdmin extends Command
{
    protected $signature = 'mritcong:admin:create
        {--database-user= : Expected PostgreSQL connection username}';

    protected $description = 'Securely provision the first MRITCONG Super Administrator';

    public function handle(): int
    {
        $this->newLine();
        $this->info('MRITCONG | Super Administrator Provisioning');
        $this->newLine();

        /*
        |--------------------------------------------------------------------------
        | Environment and Database Protection
        |--------------------------------------------------------------------------
        */

        if (! app()->environment('local')) {
            $this->error('This bootstrap command is restricted to the local environment.');

            return self::FAILURE;
        }

        if (! $this->input->isInteractive()) {
            $this->error('Interactive account provisioning is required.');

            return self::FAILURE;
        }

        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->error('A PostgreSQL connection is required.');

            return self::FAILURE;
        }

        $expectedUsername = (string) $this->option('database-user');
        $actualUsername = (string) DB::connection()->getConfig('username');

        if (
            $expectedUsername === ''
            || $expectedUsername !== $actualUsername
        ) {
            $this->error('Database connection verification failed.');
            $this->error('No account was created.');

            return self::FAILURE;
        }

        if (
            config('hashing.driver') !== 'argon2id'
            || ! in_array('argon2id', password_algos(), true)
        ) {
            $this->error('Argon2id password hashing must be configured.');

            return self::FAILURE;
        }

        $this->info('Database connection verified.');
        $this->info('Argon2id password hashing verified.');

        /*
        |--------------------------------------------------------------------------
        | Prevent Duplicate Administrator Provisioning
        |--------------------------------------------------------------------------
        */

        if (DB::table('users')->exists()) {
            $this->error('Personnel records already exist.');
            $this->error('This command is only for initial account provisioning.');

            return self::FAILURE;
        }

        /*
        |--------------------------------------------------------------------------
        | Collect Actual Account Information
        |--------------------------------------------------------------------------
        */

        $this->newLine();

        $name = trim((string) $this->ask('Administrator full name'));

        $email = Str::lower(
            trim((string) $this->ask('Administrator email address'))
        );

        $identityValidator = Validator::make(
            [
                'name' => $name,
                'email' => $email,
            ],
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email:rfc', 'max:255'],
            ]
        );

        if ($identityValidator->fails()) {
            foreach ($identityValidator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        /*
        |--------------------------------------------------------------------------
        | Collect Password Without Displaying It
        |--------------------------------------------------------------------------
        */

        try {
            $password = $this->secret('Password', false);

            $passwordConfirmation = $this->secret(
                'Confirm password',
                false
            );
        } catch (Throwable) {
            $this->error('Secure hidden password input is unavailable.');
            $this->error('No account was created.');

            return self::FAILURE;
        }

        $passwordValidator = Validator::make(
            [
                'password' => $password,
                'password_confirmation' => $passwordConfirmation,
            ],
            [
                'password' => [
                    'required',
                    'string',
                    'max:128',
                    'confirmed',
                    Password::min(8)
                        ->mixedCase()
                        ->numbers()
                        ->symbols(),
                ],
            ]
        );

        if ($passwordValidator->fails()) {
            foreach ($passwordValidator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        unset($passwordConfirmation, $passwordValidator);

        /*
        |--------------------------------------------------------------------------
        | Explicit Operator Confirmation
        |--------------------------------------------------------------------------
        */

        $this->newLine();

        $this->table(
            ['Property', 'Value'],
            [
                ['Name', $name],
                ['Email', $email],
                ['Account type', 'Super Administrator'],
                ['Account status', 'Active'],
                ['Email verification', 'Pending'],
            ]
        );

        if (! $this->confirm('Create this administrator account?', false)) {
            $this->warn('Account creation cancelled.');

            return self::FAILURE;
        }

        /*
        |--------------------------------------------------------------------------
        | Transactional Account Creation and Audit Recording
        |--------------------------------------------------------------------------
        */

        try {
            $passwordHash = Hash::make($password);

            unset($password);

            if (
                password_get_info($passwordHash)['algoName']
                !== 'argon2id'
            ) {
                $this->error('Unexpected password hashing algorithm.');

                return self::FAILURE;
            }

            $userId = DB::transaction(
                function () use ($name, $email, $passwordHash) {

                    /*
                    | Prevent concurrent bootstrap operations.
                    */

                    DB::statement(
                        'LOCK TABLE users IN SHARE ROW EXCLUSIVE MODE'
                    );

                    if (DB::table('users')->exists()) {
                        return null;
                    }

                    $timestamp = now();

                    $userId = DB::table('users')->insertGetId([
                        'name' => $name,
                        'email' => $email,
                        'password' => $passwordHash,
                        'account_type' => 'super_admin',
                        'is_active' => true,
                        'email_verified_at' => null,
                        'last_login_at' => null,
                        'deactivated_at' => null,
                        'created_at' => $timestamp,
                        'updated_at' => $timestamp,
                    ]);

                    DB::table('audit_logs')->insert([
                        'public_id' => (string) Str::uuid(),
                        'congress_edition_id' => null,
                        'actor_user_id' => null,
                        'actor_type' => 'system',
                        'actor_role' => null,
                        'module' => 'personnel',
                        'action' => 'super_admin.provisioned',
                        'subject_type' => 'user',
                        'subject_id' => (string) $userId,
                        'result' => 'success',
                        'before_values' => null,
                        'after_values' => json_encode([
                            'account_type' => 'super_admin',
                            'is_active' => true,
                            'email_verified' => false,
                        ], JSON_THROW_ON_ERROR),
                        'metadata' => json_encode([
                            'source' => 'artisan',
                            'command' => 'mritcong:admin:create',
                        ], JSON_THROW_ON_ERROR),
                        'reason' => 'Initial authorized system provisioning',
                        'occurred_at' => $timestamp,
                    ]);

                    return $userId;
                }
            );

            unset($passwordHash);

            if ($userId === null) {
                $this->error('Personnel records already exist.');
                $this->error('No additional administrator was created.');

                return self::FAILURE;
            }

        } catch (Throwable $exception) {
            $this->error('Administrator provisioning failed.');
            $this->error('Error type: '.get_class($exception));
            $this->error('Verify the database record counts before retrying.');

            return self::FAILURE;
        }

        /*
        |--------------------------------------------------------------------------
        | Successful Provisioning
        |--------------------------------------------------------------------------
        */

        $this->newLine();

        $this->info('Super Administrator created successfully.');
        $this->info('User ID: '.$userId);
        $this->info('Account type: super_admin');
        $this->info('Account status: active');
        $this->info('Password hashing: Argon2id');
        $this->info('Audit record created successfully.');
        $this->warn('Email verification is pending.');

        $this->newLine();
        $this->comment('No email was dispatched during provisioning.');

        return self::SUCCESS;
    }
}
