<?php

namespace App\Http\Middleware;

use App\Services\PersonnelPrivacy;
use App\Services\PersonnelManagement;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class EnsurePersonnelPrivacy
{
    public function __construct(private PersonnelPrivacy $privacy) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession() || $request->routeIs('personnel.privacy.*', 'logout')) {
            return $next($request);
        }

        $guard = Auth::guard('web');
        $user = $guard->user();
        $login = $request->routeIs('login', 'login.store', 'two-factor.login', 'two-factor.login.store');
        if (! $user && ! $login) {
            return $next($request);
        }

        // The login view presents the current notice inline. No guest pre-login redirect.
        if (! $user && $request->routeIs('login') && $request->isMethod('GET')) {
            return $next($request);
        }

        $policy = $this->privacy->current();
        if ($user) {
            if (! $policy || ! $this->privacy->acknowledged((int) $user->getAuthIdentifier(), $policy)) {
                return $this->notice($request);
            }
            return $next($request);
        }

        if ($request->routeIs('login.store') && $request->isMethod('POST')) {
            // A fresh login submission must explicitly acknowledge the current version.
            // A previous guest ticket cannot substitute for the checkbox.
            $request->session()->forget([PersonnelPrivacy::TICKET, 'login.id', 'login.remember', PersonnelManagement::CHALLENGE_GENERATION]);
            if (! $policy) {
                throw ValidationException::withMessages(['acknowledge' => 'The approved personnel privacy notice is unavailable. Please contact the system administrator.']);
            }
            $data = $request->validate([
                'acknowledge' => ['required', 'accepted'],
                'policy_id' => ['required', 'integer'],
                'policy_hash' => ['required', 'string', 'size:64'],
            ]);
            if ((int) $data['policy_id'] !== (int) $policy->id || ! hash_equals($policy->content_hash, $data['policy_hash'])) {
                throw ValidationException::withMessages(['acknowledge' => 'The privacy notice changed. Please read and acknowledge the current version.']);
            }
            $request->session()->put(PersonnelPrivacy::TICKET, $this->privacy->ticket($policy));
        }

        $ticket = $request->session()->get(PersonnelPrivacy::TICKET);
        if (! $this->privacy->matches($ticket, $policy)) {
            $request->session()->forget([PersonnelPrivacy::TICKET, 'login.id', 'login.remember', PersonnelManagement::CHALLENGE_GENERATION]);
            return $this->restartLogin($request);
        }

        $response = $next($request);
        // The guest's acknowledgment is attached to an identity only after
        // successful authentication (including the second factor if enabled).
        if ($request->isMethod('POST') && $guard->check()) {
            try {
                $recorded = $this->privacy->record((int) $guard->id(), $ticket);
            } catch (Throwable $exception) {
                report($exception);
                $recorded = false;
            }
            $request->session()->forget(PersonnelPrivacy::TICKET);
            if (! $recorded) {
                $guard->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
                return $this->restartLogin($request);
            }
        }
        return $response;
    }

    private function restartLogin(Request $request): Response
    {
        if ($request->header('X-Inertia')) {
            return Inertia::location(route('login'));
        }
        if ($request->expectsJson()) {
            return response()->json(['message' => 'Please sign in again and acknowledge the current personnel privacy notice.'], 403);
        }
        return redirect()->route('login', [], 303);
    }

    private function notice(Request $request): Response
    {
        if ($request->header('X-Inertia')) {
            return Inertia::location(route('personnel.privacy.show'));
        }
        if ($request->expectsJson()) {
            return response()->json(['message' => 'Personnel privacy acknowledgment required.', 'privacy_url' => route('personnel.privacy.show')], 403);
        }
        return redirect()->route('personnel.privacy.show', [], 303);
    }
}
