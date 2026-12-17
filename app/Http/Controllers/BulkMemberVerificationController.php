<?php
namespace App\Http\Controllers;

use App\Services\BulkMemberVerification;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class BulkMemberVerificationController extends Controller
{
    public function show(Request $request)
    {
        return response()->view('public.bulk-member-verification',['result'=>$request->session()->pull('bulk_member_verification_result')])
            ->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer')->header('X-Robots-Tag','noindex, nofollow');
    }
    public function verify(Request $request,BulkMemberVerification $service)
    {
        // Do not use validation redirects that flash the private token into old input.
        $token=$request->input('token');
        if(!is_string($token)||!preg_match('/\A[a-f0-9]{64}\z/D',$token)||!$request->boolean('confirm')){
            return response()->view('public.bulk-member-verification',['result'=>'invalid'],422)->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer');
        }
        $result=$service->verify($token);
        return redirect('/register/bulk/member-verification',303)->with('bulk_member_verification_result',$result??'invalid');
    }
}
