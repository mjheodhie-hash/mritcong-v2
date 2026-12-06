<?php
namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Laravel\Fortify\Http\Controllers\NewPasswordController;

final class PersonnelNewPasswordController extends NewPasswordController
{
    public function store(Request $request): Responsable
    {
        $key='personnel-reset-submit:ip:'.hash('sha256',(string)$request->ip());
        if(RateLimiter::tooManyAttempts($key,15))return $this->result(['email'=>'Too many attempts. Try again in a minute.'],429);
        RateLimiter::hit($key,60);
        $validator=Validator::make($request->only(['email','token','password','password_confirmation']),[
            'email'=>'required|string|email|max:254','token'=>'required|string|regex:/\A[a-f0-9]{64}\z/D',
            'password'=>['required','string','confirmed',PasswordRule::defaults()],
        ]);
        // Do not flash any credentials or tokens into the session.
        if($validator->fails())return $this->result($validator->errors()->toArray(),422);
        $v=$validator->validated();
        try {
            $ok=DB::transaction(function()use($v){
                $user=User::query()->whereRaw('lower(email) = ?',[Str::lower($v['email'])])->where('is_active',true)->whereNotNull('email_verified_at')->lockForUpdate()->first();
                if(!$user||!in_array($user->account_type?->value,['super_admin','committee'],true)||!Password::broker('users')->tokenExists($user,$v['token']))return false;
                $user->forceFill(['password'=>$v['password'],'remember_token'=>Str::random(60),'session_generation'=>(int)$user->session_generation+1])->save();
                Password::broker('users')->deleteToken($user);
                if(config('session.driver')==='database'&&(config('session.connection')?:config('database.default'))===config('database.default')) DB::table(config('session.table','sessions'))->where('user_id',$user->id)->delete();
                DB::table('email_messages')->where('recipient_user_id',$user->id)->where('kind','password_reset')->where('status','pending')->update(['status'=>'cancelled','cancelled_at'=>now(),'last_error_code'=>'reset_token_used','payload_ciphertext'=>null,'payload_purged_at'=>now(),'updated_at'=>now()]);
                DB::table('audit_logs')->insert(['public_id'=>(string)Str::uuid(),'actor_type'=>'system','module'=>'authentication','action'=>'personnel.password_reset','subject_type'=>'user','subject_id'=>(string)$user->id,'result'=>'success','occurred_at'=>now()]);
                return true;
            });
        }catch(\Throwable){\Illuminate\Support\Facades\Log::warning('Personnel password reset could not be completed.');$ok=false;}
        if(!$ok)return $this->result(['email'=>'This reset link is invalid, expired or already used. Request a new link.'],422);
        $request->session()->invalidate();$request->session()->regenerateToken();
        return $this->result([],200);
    }
    private function result(array $errors,int $status): Responsable
    {
        return new class($errors,$status) implements Responsable {
            public function __construct(private array $errors,private int $status) {}
            public function toResponse($request) {
                if($this->errors)return $request->expectsJson()?response()->json(['message'=>'Password reset could not be completed.','errors'=>$this->errors],$this->status):redirect()->route('password.reset',['token'=>'continue'],303)->withErrors($this->errors);
                return $request->expectsJson()?response()->json(['message'=>'Password updated. Sign in again.']):redirect()->route('login',[],303)->with('status','Password updated. Sign in again.');
            }
        };
    }
}
