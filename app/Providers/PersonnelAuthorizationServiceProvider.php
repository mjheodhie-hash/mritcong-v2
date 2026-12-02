<?php

namespace App\Providers;

use App\Models\CompetitionRegistration;
use App\Models\Registration;
use App\Models\User;
use App\Policies\CompetitionRegistrationPolicy;
use App\Policies\RegistrationPolicy;
use App\Services\PersonnelAuthorization;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class PersonnelAuthorizationServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        foreach (['admin', 'audit.view', 'workspace', 'edition.configure',
            'finance.reconcile', 'registration.view', 'registration.manage',
            'attendance.view', 'attendance.manage', 'evaluation.view', 'evaluation.support',
            'certificate.view', 'certificate.support', 'registration.reports',
            'competition.view', 'competition.manage', 'competition.eligibility',
            'competition.reports'] as $ability) {
            Gate::define('mritcong.'.$ability, static function (User $user, mixed $edition = null) use ($ability): bool {
                return app(PersonnelAuthorization::class)->allows($user, $ability, $edition);
            });
        }

        Gate::policy(Registration::class, RegistrationPolicy::class);
        Gate::policy(CompetitionRegistration::class, CompetitionRegistrationPolicy::class);
    }
}
