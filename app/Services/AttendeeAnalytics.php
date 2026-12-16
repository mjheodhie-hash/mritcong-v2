<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Aggregates only approved current occupants; never exposes individual contact data. */
final class AttendeeAnalytics
{
    public static function rules(): array
    {
        return [
            'schools'=>'sometimes|array|list|max:100','schools.*'=>'integer|distinct|min:1',
            'kinds'=>'sometimes|array|list|max:2','kinds.*'=>'distinct|in:individual,bulk',
            'roles'=>'sometimes|array|list|max:5','roles.*'=>'distinct|in:student,faculty,professional,other,unknown',
            'levels'=>'sometimes|array|list|max:6','levels.*'=>'distinct|in:junior_high,senior_high,undergraduate,postgraduate,other,not_recorded',
            'programs'=>'sometimes|array|list|max:100','programs.*'=>'string|distinct|max:255',
            'years'=>'sometimes|array|list|max:12','years.*'=>'distinct|in:Grade 7,Grade 8,Grade 9,Grade 10,Grade 11,Grade 12,1st Year,2nd Year,3rd Year,4th Year,5th Year,Other,not_recorded',
            'attendance'=>'sometimes|in:all,present,not_present',
        ];
    }

    public static function normalize(array $filters): array
    {
        $filters+=['schools'=>[],'kinds'=>[],'roles'=>[],'levels'=>[],'programs'=>[],'years'=>[],'attendance'=>'all'];
        $filters['schools']=array_map('strval',$filters['schools']);
        return $filters;
    }

    public static function apply($base, array $filters): void
    {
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
        // EXISTS keeps one current attendee counted once even with historical records.
        if($filters['attendance']!=='all')$base->whereExists(ReportingFacts::attendance()->selectRaw('1'), 'and', $filters['attendance']==='not_present');
    }

    public function build(Request $request, int $edition): array
    {
        $filters=self::normalize($request->validate(self::rules()));
        $base=ReportingFacts::approved($edition);
        $options=[
            'schools'=>(clone $base)->selectRaw('r.institution_id::text as value, min(r.institution_name_snapshot) as label')->groupBy('r.institution_id')->orderBy('label')->get(),
            'programs'=>(clone $base)->whereNotNull('p.program')->select('p.program as value','p.program as label')->distinct()->orderBy('label')->get(),
        ];
        self::apply($base,$filters);
        $schoolRows=(clone $base)->selectRaw("r.institution_id::text as id, min(r.institution_name_snapshot) as label, count(*) filter (where r.kind='individual') as individual, count(*) filter (where r.kind='bulk') as bulk, count(*) as total")
            ->groupBy('r.institution_id')->orderByDesc('total')->orderBy('label')->orderBy('id')->get()->map(fn($s)=>['id'=>$s->id,'label'=>$s->label,'individual'=>(int)$s->individual,'bulk'=>(int)$s->bulk,'total'=>(int)$s->total])->values();
        $totals=ReportingFacts::counts($base)->first();
        $group=static function($base,string $column){return (clone $base)->selectRaw("coalesce($column,'Not recorded') as label, count(*) as total")->groupByRaw("coalesce($column,'Not recorded')")->orderByDesc('total')->orderBy('label')->get()->map(fn($row)=>['label'=>$row->label,'total'=>(int)$row->total])->values();};
        return ['filters'=>$filters,'options'=>$options,'schools'=>$schoolRows,'roles'=>$group($base,'p.role'),'levels'=>$group($base,'p.education_level'),'programs'=>$group($base,'p.program'),'years'=>$group($base,'p.year_level'),'totals'=>array_map('intval',(array)$totals)];
    }
}
