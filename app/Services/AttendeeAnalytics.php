<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Aggregates only approved current occupants; never exposes individual contact data. */
final class AttendeeAnalytics
{
    public function build(Request $request, int $edition): array
    {
        $filters=$request->validate([
            'schools'=>'sometimes|array|max:100','schools.*'=>'integer|distinct|min:1',
            'kinds'=>'sometimes|array|max:2','kinds.*'=>'distinct|in:individual,bulk',
            'roles'=>'sometimes|array|max:5','roles.*'=>'distinct|in:student,faculty,professional,other,unknown',
            'levels'=>'sometimes|array|max:6','levels.*'=>'distinct|in:junior_high,senior_high,undergraduate,postgraduate,other,not_recorded',
            'programs'=>'sometimes|array|max:100','programs.*'=>'string|distinct|max:255',
            'years'=>'sometimes|array|max:12','years.*'=>'distinct|in:Grade 7,Grade 8,Grade 9,Grade 10,Grade 11,Grade 12,1st Year,2nd Year,3rd Year,4th Year,5th Year,Other,not_recorded',
            'attendance'=>'sometimes|in:all,present,not_present',
        ]);
        $filters+=['schools'=>[],'kinds'=>[],'roles'=>[],'levels'=>[],'programs'=>[],'years'=>[],'attendance'=>'all'];
        $filters['schools']=array_map('strval',$filters['schools']);
        $base=DB::table('participants as p')->join('registrations as r','r.id','=','p.registration_id')
            ->where('r.congress_edition_id',$edition)->where('r.status','approved')->where('p.status','active');
        $options=[
            'schools'=>(clone $base)->selectRaw('r.institution_id::text as value, min(r.institution_name_snapshot) as label')->groupBy('r.institution_id')->orderBy('label')->get(),
            'programs'=>(clone $base)->whereNotNull('p.program')->select('p.program as value','p.program as label')->distinct()->orderBy('label')->get(),
        ];
        foreach(['schools'=>'r.institution_id','kinds'=>'r.kind','roles'=>'p.role','programs'=>'p.program'] as $key=>$column) {
            if($filters[$key])$base->whereIn($column,$filters[$key]);
        }
        foreach(['levels'=>'p.education_level','years'=>'p.year_level'] as $key=>$column) {
            if(!$filters[$key])continue;
            $base->where(function($q)use($filters,$key,$column){
                $values=array_values(array_diff($filters[$key],['not_recorded']));
                if($values)$q->whereIn($column,$values);
                if(in_array('not_recorded',$filters[$key],true))$q->orWhereNull($column);
            });
        }
        // EXISTS rather than joining one-to-many records keeps every person counted once.
        $attendance="EXISTS (SELECT 1 FROM attendance_records a WHERE a.participant_id=p.id AND a.registration_id=r.id AND a.congress_edition_id=r.congress_edition_id AND a.occupant_version=p.occupant_version AND a.voided_at IS NULL)";
        $evaluation="EXISTS (SELECT 1 FROM evaluation_submissions s JOIN attendance_records a ON a.id=s.attendance_record_id WHERE s.participant_id=p.id AND s.registration_id=r.id AND s.congress_edition_id=r.congress_edition_id AND s.occupant_version=p.occupant_version AND s.voided_at IS NULL AND a.participant_id=p.id AND a.occupant_version=p.occupant_version AND a.voided_at IS NULL)";
        $certificate="EXISTS (SELECT 1 FROM certificates c JOIN evaluation_submissions s ON s.id=c.evaluation_submission_id JOIN attendance_records a ON a.id=s.attendance_record_id WHERE c.participant_id=p.id AND c.registration_id=r.id AND c.congress_edition_id=r.congress_edition_id AND c.occupant_version=p.occupant_version AND c.status='issued' AND c.revoked_at IS NULL AND s.participant_id=p.id AND s.occupant_version=p.occupant_version AND s.voided_at IS NULL AND a.participant_id=p.id AND a.occupant_version=p.occupant_version AND a.voided_at IS NULL)";
        if($filters['attendance']!=='all')$base->whereRaw(($filters['attendance']==='not_present'?'NOT ':'').$attendance);
        $schoolRows=(clone $base)->selectRaw("r.institution_id::text as id, min(r.institution_name_snapshot) as label, count(*) filter (where r.kind='individual') as individual, count(*) filter (where r.kind='bulk') as bulk, count(*) as total")
            ->groupBy('r.institution_id')->orderByDesc('total')->orderBy('label')->orderBy('id')->get()->map(fn($s)=>['id'=>$s->id,'label'=>$s->label,'individual'=>(int)$s->individual,'bulk'=>(int)$s->bulk,'total'=>(int)$s->total])->values();
        $totals=(clone $base)->selectRaw("count(*) as approved, count(*) filter (where $attendance) as present, count(*) filter (where $evaluation) as evaluated, count(*) filter (where $certificate) as issued")->first();
        $group=static function($base,string $column){return (clone $base)->selectRaw("coalesce($column,'Not recorded') as label, count(*) as total")->groupByRaw("coalesce($column,'Not recorded')")->orderByDesc('total')->orderBy('label')->get()->map(fn($row)=>['label'=>$row->label,'total'=>(int)$row->total])->values();};
        return ['filters'=>$filters,'options'=>$options,'schools'=>$schoolRows,'roles'=>$group($base,'p.role'),'levels'=>$group($base,'p.education_level'),'programs'=>$group($base,'p.program'),'years'=>$group($base,'p.year_level'),'totals'=>array_map('intval',(array)$totals)];
    }
}
