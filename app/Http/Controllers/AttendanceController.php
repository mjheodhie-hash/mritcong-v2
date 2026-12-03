<?php
namespace App\Http\Controllers;

use App\Services\IndividualAttendance;
use App\Services\TicketQr;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

final class AttendanceController extends Controller
{
    public function index(Request $request,IndividualAttendance $service){
        $e=$service->current();$user=$request->user();
        abort_unless($e?$user->can('mritcong.attendance.view',$e->id):$user->can('mritcong.admin'),403);
        $rows=$e?DB::table('attendance_records as a')->join('participants as p','p.id','=','a.participant_id')->join('registrations as r','r.id','=','a.registration_id')
            ->where('a.congress_edition_id',$e->id)->whereNull('a.voided_at')->orderByDesc('a.checked_in_at')->paginate(25,['a.id','a.checked_in_at','p.full_name','r.reference_code','r.institution_name_snapshot']):null;
        return Inertia::render('admin/attendance',['edition'=>$e?->title,'open'=>$e?$service->open($e):false,'canScan'=>$e?$user->can('mritcong.attendance.manage',$e->id):false,'rows'=>$rows,'csrf'=>csrf_token()]);
    }
    public function scan(Request $request,IndividualAttendance $service){
        $v=$request->validate(['token'=>['required','string','regex:/\A[a-f0-9]{64}\z/D'],'request_id'=>'required|uuid','source'=>'required|in:camera,qr_image,keyboard_scanner','selected'=>'sometimes|required|array|min:1|max:500','selected.*.id'=>'required|integer|distinct|min:1','selected.*.version'=>'required|integer|min:1']);
        return response()->json($service->scan($request->user(),$v['token'],$v['request_id'],$v['source'],$v['selected']??null))->header('Cache-Control','private, no-store');
    }
    public function groupRoster(Request $request,IndividualAttendance $service){
        $v=$request->validate(['token'=>['required','string','regex:/\A[a-f0-9]{64}\z/D']]);
        return response()->json($service->groupRoster($request->user(),$v['token']))->header('Cache-Control','private, no-store');
    }
    public function ticket(Request $request,int $registration,IndividualAttendance $service){
        $e=$service->current();abort_unless($e&&$request->user()->can('mritcong.registration.view',$e->id),403);
        $ticket=$service->ticket($e,$registration);abort_unless($ticket,404);
        $token=Crypt::decryptString($ticket->token_ciphertext);abort_unless(hash_equals($ticket->token_hash,hash('sha256',$token)),409);
        return response()->view('personnel.ticket',['ticket'=>$ticket,'title'=>$e->title,'qr'=>TicketQr::svg($token)])
            ->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer')->header('X-Robots-Tag','noindex, nofollow');
    }
}
