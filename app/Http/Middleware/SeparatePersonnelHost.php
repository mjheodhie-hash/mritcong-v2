<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class SeparatePersonnelHost
{
    public function handle(Request $request, Closure $next): Response
    {
        $public = strtolower(trim((string) config('mritcong-access.public_host')));
        $staff = strtolower(trim((string) config('mritcong-access.personnel_host')));
        // Legacy/local compatibility until a separate protected hostname is provisioned.
        if ($public === '' && $staff === '') return $this->protectInternalResponse($request, $next($request));
        abort_unless($public !== '' && $staff !== '' && $public !== $staff
            && filter_var($public, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            && filter_var($staff, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME), 503);
        $host = strtolower($request->getHost());
        abort_unless(in_array($host, [$public, $staff], true), 404);
        if ($host === $public) {
            // Deny by default. Explicit public controllers only; an auth middleware
            // on a future route still takes precedence over this allowlist.
            $action = $request->route()?->getControllerClass();
            $allowed = [
                \App\Http\Controllers\PublicHomeController::class,
                \App\Http\Controllers\IndividualRegistrationController::class,
                \App\Http\Controllers\BulkRegistrationController::class,
                \App\Http\Controllers\RegistrationEmailController::class,
                \App\Http\Controllers\RegistrationTrackingController::class,
                \App\Http\Controllers\CompetitionController::class,
                \App\Http\Controllers\EvaluationController::class,
                \App\Http\Controllers\CertificateController::class,
                \App\Http\Controllers\Admin\SystemCustomizationController::class,
            ];
            abort_unless(in_array($action, $allowed, true) && ($request->is('/')
                || $request->is('track-registration', 'track-registration/*', 'register/*', 'evaluation', 'evaluation/*', 'certificate/*', 'brand/*', 'email-logo/*')), 404);
            // Never send authenticated personnel identity/workspace props to the public host.
            $request->attributes->set('mritcong.public_host', true);
        }
        return $this->protectInternalResponse($request, $next($request));
    }

    private function protectInternalResponse(Request $request, Response $response): Response
    {
        if ($request->is('login', 'logout', 'forgot-password', 'reset-password*', 'two-factor*', 'verify-email*', 'email/verification*', 'confirm-password*', 'user/*', 'personnel/*', 'admin/*', 'manage/*', 'dashboard', 'settings/*')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
            $response->headers->set('Cache-Control', 'private, no-store');
        }
        return $response;
    }
}
