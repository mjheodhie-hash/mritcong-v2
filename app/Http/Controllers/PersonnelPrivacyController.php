<?php

namespace App\Http\Controllers;

use App\Services\PersonnelPrivacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PersonnelPrivacyController extends Controller
{
    public function show(PersonnelPrivacy $privacy)
    {
        $policy = $privacy->current();
        return response()->view('personnel.privacy', ['policy' => $policy], $policy ? 200 : 503)
            ->header('Cache-Control', 'no-store');
    }

    public function store(Request $request, PersonnelPrivacy $privacy)
    {
        $policy = $privacy->current();
        abort_unless($policy, 503, 'Personnel privacy notice is not available.');
        $data = $request->validate([
            'acknowledge' => ['required', 'accepted'],
            'policy_id' => ['required', 'integer'],
            'policy_hash' => ['required', 'string', 'size:64'],
        ]);
        if ((int) $data['policy_id'] !== (int) $policy->id || ! hash_equals($policy->content_hash, $data['policy_hash'])) {
            return redirect()->route('personnel.privacy.show')->withErrors(['acknowledge' => 'The notice changed. Please read the current version.']);
        }

        $ticket = $privacy->ticket($policy);
        $user = Auth::guard('web')->user();
        if ($user) {
            if (! $privacy->record((int) $user->getAuthIdentifier(), $ticket)) {
                return redirect()->route('personnel.privacy.show')->withErrors(['acknowledge' => 'The notice or account changed. Please try again.']);
            }
            $request->session()->forget(PersonnelPrivacy::TICKET);
            return redirect()->to(config('fortify.home', '/dashboard'));
        }

        // This is not a verified identity acknowledgment yet.
        $request->session()->forget(['login.id', 'login.remember']);
        $request->session()->put(PersonnelPrivacy::TICKET, $ticket);
        return redirect()->route('login');
    }
}
