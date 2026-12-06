<?php

namespace App\Http\Middleware;

use App\Services\PersonnelManagement;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class EnsureActivePersonnelSession
{
    public function handle(
        Request $request,
        Closure $next
    ): Response {
        if (! $request->hasSession()) {
            return $next($request);
        }

        $guard = Auth::guard('web');

        $session = $request->session();

        /*
        |--------------------------------------------------------------------------
        | Disable Persistent Personnel Login
        |--------------------------------------------------------------------------
        */

        if (
            $request->isMethod('POST')
            && $request->routeIs('login.store')
        ) {
            $request->merge([
                'remember' => false,
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | Protect Pending Two-Factor Authentication
        |--------------------------------------------------------------------------
        */

        if ($session->has('login.id')) {
            $challengedUserId = $session->get('login.id');

            $challenged = DB::table('users')
                ->where('id', $challengedUserId)
                ->where('is_active', true)
                ->first(['account_type', 'session_generation']);

            if (! $challenged || $session->get(PersonnelManagement::CHALLENGE_GENERATION) !== (int) $challenged->session_generation) {
                return $this->terminateSession($request);
            }

            $session->put('login.remember', false);
        }

        /*
        |--------------------------------------------------------------------------
        | Reject Invalidated Existing Sessions
        |--------------------------------------------------------------------------
        */

        $hadAuthenticatedSession = $session->has(
            $guard->getName()
        );

        $user = $guard->user();

        if ($hadAuthenticatedSession && ! $user) {
            return $this->terminateSession($request);
        }

        /*
        |--------------------------------------------------------------------------
        | Prevent Remember-Me Session Restoration
        |--------------------------------------------------------------------------
        */

        if ($guard->viaRemember()) {
            return $this->terminateSession($request);
        }

        /*
        |--------------------------------------------------------------------------
        | Validate Authenticated Personnel
        |--------------------------------------------------------------------------
        */

        if ($user && ! $user->is_active) {
            return $this->terminateSession($request);
        }

        if ($user && ($user->account_type === \App\Enums\AccountType::Committee || (int) $user->session_generation > 0 || $session->has(PersonnelManagement::SESSION_GENERATION))
            && $session->get(PersonnelManagement::SESSION_GENERATION) !== (int) $user->session_generation) {
            return $this->terminateSession($request);
        }

        return $next($request);
    }

    private function terminateSession(
        Request $request
    ): Response {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Your session has expired. Please sign in again.',
            ], 401);
        }

        return redirect()
            ->route('login')
            ->withErrors([
                'email' => 'Your session has expired. Please sign in again.',
            ]);
    }
}
