<?php

namespace App\Providers;

use App\Mail\BrevoTransport;
use App\Services\QaMailPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        Mail::extend('mritcong-resend', fn (array $config) => new \App\Mail\ResendTransport(
            app(Factory::class), (string) ($config['key'] ?? ''), (string) config('mail.from.address'),
            QaMailPolicy::enforced() ? static fn (string $recipient): bool => QaMailPolicy::current()->allowsRecipient($recipient) : null,
        ));

        // Historical provider remains available only for automated compatibility tests.
        if (app()->environment('testing')) Mail::extend('brevo', fn (array $config) => new BrevoTransport(
            app(Factory::class), (string) ($config['key'] ?? ''), (string) config('mail.from.address'),
            QaMailPolicy::enforced() ? static fn (string $recipient): bool => QaMailPolicy::current()->allowsRecipient($recipient) : null,
        ));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
