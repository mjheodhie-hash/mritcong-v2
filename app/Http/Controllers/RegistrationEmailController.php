<?php
namespace App\Http\Controllers;

use App\Services\RegistrationEmailVerification as Verification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RegistrationEmailController extends Controller
{
    public function show(Request $r,string $kind){
        [$ticket,$e]=Verification::context($r,$kind);
        if(Verification::proof($ticket,$e,$kind))return redirect('/register/'.$kind);
        $row=DB::table('registration_email_verifications')->where('ticket_key',$ticket['key'])->first();
        return response()->view('public.registration-email',['kind'=>$kind,'row'=>$row])->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer');
    }
    public function requestCode(Request $r,string $kind,Verification $service){
        [$ticket,$e]=Verification::context($r,$kind);
        $v=$r->validate(['email'=>'required|string|email:rfc|max:254|confirmed']);
        $service->request($ticket,$e,$kind,$v['email']);
        return redirect('/register/'.$kind.'/email',303)->with('verification_notice','Verification code requested. Check your inbox and spam folder.');
    }
    public function verify(Request $r,string $kind,Verification $service){
        [$ticket,$e]=Verification::context($r,$kind);
        $code=$r->input('code');
        if(!is_string($code)||!preg_match('/\A[0-9]{6}\z/D',$code)||!$service->verify($ticket,$e,$kind,$code))throw ValidationException::withMessages(['code'=>'Incorrect, expired or already used code. Request another code if needed.']);
        return redirect('/register/'.$kind,303);
    }
}
