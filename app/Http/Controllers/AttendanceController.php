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
    private function checkpoint(Request $request): string {
        return $request->validate(['checkpoint'=>'sometimes|required|in:entry'])['checkpoint']??'entry';
    }
    public function index(Request $request,IndividualAttendance $service){
        $e=$service->current();$user=$request->user();$checkpoint=$this->checkpoint($request);
        abort_unless($e?$user->can('mritcong.attendance.view',$e->id):$user->can('mritcong.admin'),403);
        $filters=\App\Services\ManagementList::filters($request,['camera','qr_image','keyboard_scanner','manual','correction']);
        $rows=$e?\App\Services\ManagementList::apply(DB::table(IndividualAttendance::checkpointTable($checkpoint).' as a')->when($checkpoint!=='entry',fn($q)=>$q->where('a.checkpoint',$checkpoint))->join('participants as p','p.id','=','a.participant_id')->join('registrations as r','r.id','=','a.registration_id')
            ->where('a.congress_edition_id',$e->id)->whereNull('a.voided_at')->orderByDesc('a.checked_in_at')->orderByDesc('a.id'),$filters,['p.full_name','r.reference_code','r.institution_name_snapshot'],'p.full_name','a.id',fn($q,$s)=>$q->where('a.source',$s))->paginate(25,['a.id','a.checked_in_at','a.source','p.full_name','r.reference_code','r.institution_name_snapshot'])->withQueryString():null;
        return Inertia::render('admin/attendance',['checkpoint'=>$checkpoint,'edition'=>$e?->title,'congressDate'=>$e?->congress_date,'open'=>$e?$service->open($e):false,'canScan'=>$e?$user->can('mritcong.attendance.manage',$e->id):false,'rows'=>$rows,'listFilters'=>$filters,'csrf'=>csrf_token()]);
    }
    public function manualSearch(Request $request,IndividualAttendance $service){
        $v=$request->validate(['query'=>'required|string|min:2|max:150']);
        abort_unless(mb_strlen(trim($v['query']))>=2,422,'Enter at least two search characters.');
        $matches=$service->manualSearch($request->user(),trim($v['query']),$this->checkpoint($request));
        return response()->json(['matches'=>array_slice($matches,0,50),'truncated'=>count($matches)>50])->header('Cache-Control','private, no-store');
    }
    public function manual(Request $request,IndividualAttendance $service){
        $v=$request->validate(['participant_id'=>'required|integer|min:1','version'=>'required|integer|min:1','request_id'=>'required|uuid','reason'=>'required|string|min:10|max:1000','confirmed'=>'accepted','attendance_id'=>'nullable|integer|min:1']);
        abort_unless(mb_strlen(trim($v['reason']))>=10,422,'Provide a verified reason.');
        return response()->json($service->manual($request->user(),(int)$v['participant_id'],(int)$v['version'],$v['request_id'],trim($v['reason']),isset($v['attendance_id'])?(int)$v['attendance_id']:null,$this->checkpoint($request)))->header('Cache-Control','private, no-store');
    }
    public function scan(Request $request,IndividualAttendance $service){
        $v=$request->validate(['token'=>['required','string','regex:/\A[a-f0-9]{64}\z/D'],'request_id'=>'required|uuid','source'=>'required|in:camera,qr_image,keyboard_scanner','selected'=>'sometimes|required|array|min:1|max:500','selected.*.id'=>'required|integer|distinct|min:1','selected.*.version'=>'required|integer|min:1']);
        return response()->json($service->scan($request->user(),$v['token'],$v['request_id'],$v['source'],$v['selected']??null,$this->checkpoint($request)))->header('Cache-Control','private, no-store');
    }
    public function groupRoster(Request $request,IndividualAttendance $service){
        $v=$request->validate(['token'=>['required','string','regex:/\A[a-f0-9]{64}\z/D']]);
        return response()->json($service->groupRoster($request->user(),$v['token'],$this->checkpoint($request)))->header('Cache-Control','private, no-store');
    }
    public function personalTicket(Request $request,int $participant,IndividualAttendance $service){
        $e=$service->current();abort_unless($e&&$request->user()->can('mritcong.registration.view',$e->id),403);
        $ticket=$service->personalTicket($e,$participant);abort_unless($ticket,404);
        $token=Crypt::decryptString($ticket->token_ciphertext);abort_unless(hash_equals($ticket->token_hash,hash('sha256',$token)),409);
        return response()->view('personnel.ticket',['ticket'=>$ticket,'title'=>$e->title,'qr'=>TicketQr::svg($token)])
            ->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer')->header('X-Robots-Tag','noindex, nofollow');
    }
    public function ticket(Request $request,int $registration,IndividualAttendance $service){
        $e=$service->current();abort_unless($e&&$request->user()->can('mritcong.registration.view',$e->id),403);
        $ticket=$service->ticket($e,$registration);abort_unless($ticket,404);
        $token=Crypt::decryptString($ticket->token_ciphertext);abort_unless(hash_equals($ticket->token_hash,hash('sha256',$token)),409);
        return response()->view('personnel.ticket',['ticket'=>$ticket,'title'=>$e->title,'qr'=>TicketQr::svg($token)])
            ->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer')->header('X-Robots-Tag','noindex, nofollow');
    }
}
