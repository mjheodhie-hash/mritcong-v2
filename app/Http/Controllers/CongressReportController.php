<?php
namespace App\Http\Controllers;

use App\Services\IndividualAttendance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

final class CongressReportController extends Controller
{
    private function query(Request $r): array {
        $e=app(IndividualAttendance::class)->current();abort_unless($e?$r->user()->can('mritcong.registration.reports',$e->id):$r->user()->can('mritcong.admin'),403);
        $search=$r->query('search','');$status=$r->query('status','all');abort_unless(is_string($search)&&mb_strlen($search)<=100&&in_array($status,['all','pending','approved','on_hold','rejected','cancelled'],true),422);
        $q=DB::table('participants as p')->join('registrations as r','r.id','=','p.registration_id')->where('r.congress_edition_id',$e?->id??0)->where('r.kind','individual')
            ->select(['p.id','p.full_name','r.reference_code','r.institution_name_snapshot','r.status','r.amount_due_centavos'])
            ->selectSub(DB::table('attendance_records as a')->whereColumn('a.participant_id','p.id')->whereColumn('a.occupant_version','p.occupant_version')->whereNull('a.voided_at')->select('checked_in_at')->limit(1),'checked_in_at')
            ->selectSub(DB::table('evaluation_submissions as s')->whereColumn('s.participant_id','p.id')->whereColumn('s.occupant_version','p.occupant_version')->whereNull('s.voided_at')->select('submitted_at')->limit(1),'evaluated_at');
        if($search!=='')$q->where(fn($q)=>$q->where('p.full_name','ilike','%'.$search.'%')->orWhere('r.reference_code','ilike','%'.$search.'%')->orWhere('r.institution_name_snapshot','ilike','%'.$search.'%'));
        if($status!=='all')$q->where('r.status',$status);
        return [$e,$q->orderBy('p.id'),$search,$status];
    }
    public function index(Request $r) {
        [$e,$q,$search,$status]=$this->query($r);return Inertia::render('admin/congress-report',['edition'=>$e?->title,'rows'=>$q->paginate(25)->withQueryString(),'search'=>$search,'status'=>$status]);
    }
    public function csv(Request $r) {
        [$e,$q]=$this->query($r);$safe=static function($value){$value=(string)$value;return preg_match('/^[\s\x00-\x1f]*[=+@-]|^[\t\r\n]/u',$value)?"'".$value:$value;};
        return response()->streamDownload(function()use($q,$safe){$f=fopen('php://output','wb');fputcsv($f,['Reference','Participant','Institution','Registration status','Amount due (PHP)','Attendance (Manila)','Evaluation (Manila)'],',','"','');foreach($q->cursor() as $row){fputcsv($f,array_map($safe,[$row->reference_code,$row->full_name,$row->institution_name_snapshot,$row->status,number_format($row->amount_due_centavos/100,2,'.',''),$row->checked_in_at?\Carbon\CarbonImmutable::parse($row->checked_in_at)->setTimezone('Asia/Manila')->format('Y-m-d H:i:s'):'',$row->evaluated_at?\Carbon\CarbonImmutable::parse($row->evaluated_at)->setTimezone('Asia/Manila')->format('Y-m-d H:i:s'):'']),',','"','');}fclose($f);},'mritcong-individual-report.csv',['Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'private, no-store']);
    }
}
