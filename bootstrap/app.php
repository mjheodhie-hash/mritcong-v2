<?php

use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\EnsureActivePersonnelSession;
use App\Http\Middleware\EnsurePersonnelPrivacy;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: [
            'appearance',
            'sidebar_state',
        ]);

        $middleware->web(prepend: [\App\Http\Middleware\SeparatePersonnelHost::class]);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            EnsureActivePersonnelSession::class,
            EnsurePersonnelPrivacy::class,
        ]);

        $middleware->appendToPriorityList(
            StartSession::class,
            EnsureActivePersonnelSession::class
        );

        $middleware->appendToPriorityList(
            EnsureActivePersonnelSession::class,
            EnsurePersonnelPrivacy::class
        );

        $middleware->authenticateSessions();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Guest pages suppress referrers for privacy. A subsequent branding image
        // GET can become the session's previous URL. Never send failed registration
        // email submissions back to that asset (or another unrelated page).
        $exceptions->render(function (\Illuminate\Validation\ValidationException $exception, Request $request) {
            if ($request->isMethod('POST') && ! $request->expectsJson()
                && preg_match('~\Aregister/(individual|bulk|competition)/email/(request|verify)\z~D', $request->path(), $matches)) {
                $exception->redirectTo('/register/'.$matches[1].'/email');
            }

            // Keep Laravel's normal validation response, error bag and JSON 422.
            return null;
        });
        $exceptions->render(function (\Illuminate\Contracts\Cache\LockTimeoutException $exception, Request $request) {
            $message = 'Another request is still being processed. Wait a moment, then reload and check the result before trying again.';
            $response = $request->expectsJson() ? response()->json(['message'=>$message],409) : response($message,409);
            return $response->header('Cache-Control','private, no-store');
        });
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) =>
                $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
