<?php
namespace App\Http\Controllers;

use App\Models\User;
use App\Services\CongressDelivery;
use App\Services\QaMailPolicy;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Laravel\Fortify\Http\Controllers\PasswordResetLinkController;
use Laravel\Fortify\Http\Requests\SendPasswordResetLinkRequest;

final class PersonnelPasswordResetLinkController extends PasswordResetLinkController
{
    public function store(SendPasswordResetLinkRequest $request): Responsable
    {
        $email=Str::lower(trim((string)$request->input('email')));
        $ip='personnel-reset-request:ip:'.hash('sha256',(string)$request->ip());
        $account='personnel-reset-request:email:'.hash('sha256',$email);
        $limited=RateLimiter::tooManyAttempts($ip,20)||RateLimiter::tooManyAttempts($account,5);
        (new \Illuminate\Support\Timebox)->call(function()use($limited,$email,$ip,$account){
        if(!$limited) {
            RateLimiter::hit($ip,60); RateLimiter::hit($account,3600);
            try {
                DB::transaction(function()use($email){
                    $service=app(CongressDelivery::class);
                    if(strlen($email)>254||!$service->ready())return;
                    $user=User::query()->whereRaw('lower(email) = ?',[$email])->where('is_active',true)->whereNotNull('email_verified_at')->lockForUpdate()->first();
                    if(!$user||!in_array($user->account_type?->value,['super_admin','committee'],true))return;
                    $edition=DB::table('congress_editions')->where('status','published')->where('is_current',true)->first();
                    if(!$edition||(QaMailPolicy::enforced()&&(!QaMailPolicy::current()->allowsEdition($edition)||!QaMailPolicy::current()->allowsRecipient($user->email))))return;
                    Password::broker('users')->sendResetLink(['email'=>$user->email],function($recipient,$token)use($service,$edition){
                        $service->passwordReset($recipient,$token,(int)$edition->id);
                    });
                });
            }catch(\Throwable){\Illuminate\Support\Facades\Log::warning('Personnel password reset request could not be queued.');}
        }
        },500000);
        // Identical response for known, unknown, disabled, blocked and rate-limited addresses.
        return new class implements Responsable {
            public function toResponse($request) {
                $message='If this account can receive a password reset email, a private link will be sent. Check your inbox and spam folder.';
                return $request->expectsJson()?response()->json(['message'=>$message]):back()->with('status',$message);
            }
        };
    }
}
