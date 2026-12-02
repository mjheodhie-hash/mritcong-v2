<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Throwable;

class PersonnelSecurityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        /*
        |--------------------------------------------------------------------------
        | Active Personnel Authentication Provider
        |--------------------------------------------------------------------------
        */

        Auth::provider(
            'mritcong-personnel',
            function ($app, array $config) {
                return (
                    new EloquentUserProvider(
                        $app['hash'],
                        $config['model']
                    )
                )->withQuery(
                    fn ($query) => $query->where(
                        'is_active',
                        true
                    )
                );
            }
        );

        /*
        |--------------------------------------------------------------------------
        | Shared Personnel Password Policy
        |--------------------------------------------------------------------------
        */

        Password::defaults(
            fn () => Password::min(8)
                ->max(128)
                ->mixedCase()
                ->numbers()
                ->symbols()
        );

        /*
        |--------------------------------------------------------------------------
        | Successful Personnel Login
        |--------------------------------------------------------------------------
        */

        Event::listen(Login::class, function (Login $event): void {
            if (
                $event->guard !== 'web'
                || ! ($event->user instanceof User)
            ) {
                return;
            }

            $userId = $event->user->getAuthIdentifier();

            try {
                $recorded = DB::transaction(
                    function () use ($userId, $event) {

                        $user = DB::table('users')
                            ->where('id', $userId)
                            ->lockForUpdate()
                            ->first([
                                'id',
                                'account_type',
                                'is_active',
                            ]);

                        if (! $user || ! $user->is_active) {
                            return false;
                        }

                        $timestamp = now();

                        DB::table('users')
                            ->where('id', $userId)
                            ->update([
                                'last_login_at' => $timestamp,
                                'updated_at' => $timestamp,
                            ]);

                        DB::table('audit_logs')->insert([
                            'public_id' => (string) Str::uuid(),

                            'congress_edition_id' => null,

                            'actor_user_id' => $userId,

                            'actor_type' => 'personnel',

                            'actor_role' => $user->account_type,

                            'module' => 'authentication',

                            'action' => 'personnel.login',

                            'subject_type' => 'user',

                            'subject_id' => (string) $userId,

                            'result' => 'success',

                            'metadata' => json_encode([
                                'guard' => $event->guard,
                                'remember' => $event->remember,
                            ], JSON_THROW_ON_ERROR),

                            'occurred_at' => $timestamp,
                        ]);

                        return true;
                    }
                );
            } catch (Throwable $exception) {
                $this->invalidateCurrentSession();

                throw $exception;
            }

            /*
            | Recheck account status after credential verification.
            | This prevents completing a login when an account was
            | deactivated during authentication.
            */

            if (! $recorded) {
                $this->invalidateCurrentSession();

                throw ValidationException::withMessages([
                    'email' => trans('auth.failed'),
                ]);
            }
        });
    }

    private function invalidateCurrentSession(): void
    {
        if (request()->hasSession()) {
            request()->session()->invalidate();

            request()->session()->regenerateToken();
        }
    }
}
