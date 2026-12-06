<?php

namespace App\Http\Controllers;

use App\Services\CommitteeInvitations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Throwable;

final class PersonnelActivationController extends Controller
{
    private function page(string $invitation, ?string $error = null, int $status = 200)
    {
        return response()->view('personnel.activate', [
            'invitation' => $invitation,
            'error' => $error,
        ], $status)->header('Cache-Control', 'no-store, private')->header('Referrer-Policy','no-referrer')
            ->header('X-Content-Type-Options','nosniff')->header('X-Frame-Options','DENY');
    }

    public function show(string $invitation)
    {
        return $this->page($invitation);
    }

    public function activate(Request $request, string $invitation, CommitteeInvitations $service)
    {
        if ($request->input('operation') === 'check_link') {
            $token = $request->input('token');
            $error = is_string($token) && preg_match('/^[a-f0-9]{64}$/D', $token)
                ? $service->activationLinkError($invitation, $token) : 'This invitation link is invalid.';
            return response()->json(['valid' => $error === null, 'message' => $error], $error === null ? 200 : 422)
                ->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
        }
        // Never flash the submitted token or password into the session. Failed submissions require reopening the original link.
        $validator = Validator::make($request->only(['token','password','password_confirmation']), [
            'token' => ['required','string','regex:/^[a-f0-9]{64}$/D'],
            'password' => ['required','string','confirmed',Password::min(8)->max(128)->mixedCase()->numbers()->symbols()],
        ]);
        if ($validator->fails()) return $this->page($invitation,'Check your password requirements and confirmation. Reopen the original invitation link to try again.',422);
        try { $service->activate($invitation, $validator->validated()); }
        catch (ValidationException) { return $this->page($invitation,'Activation could not be completed. Reopen your invitation link or contact the organizer.',422); }
        catch (Throwable) { return $this->page($invitation,'Activation is temporarily unavailable. Contact the organizer if the problem persists.',503); }
        $request->session()->regenerate();
        return redirect()->route('login')->with('status','Personnel account activated. Sign in with your invited email and new password.');
    }
}
