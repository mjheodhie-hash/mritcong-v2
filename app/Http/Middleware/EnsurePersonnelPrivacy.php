<?php

namespace App\Http\Middleware;

use App\Services\PersonnelPrivacy;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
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

        $policy = $this->privacy->current();
        if ($user) {
            if (! $policy || ! $this->privacy->acknowledged((int) $user->getAuthIdentifier(), $policy)) {
                return $this->notice($request);
            }
            return $next($request);
        }

        $ticket = $request->session()->get(PersonnelPrivacy::TICKET);
        if (! $this->privacy->matches($ticket, $policy)) {
            $request->session()->forget([PersonnelPrivacy::TICKET, 'login.id', 'login.remember']);
            return $this->notice($request);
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
                return $this->notice($request);
            }
        }
        return $response;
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
