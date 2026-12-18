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
            'levels'=>'sometimes|array|list|max:100','levels.*'=>['string','distinct','max:38',function($attribute,$value,$fail){if(!ParticipantDetails::validFilter($value,32))$fail('Invalid education filter.');}],
            'programs'=>'sometimes|array|list|max:100','programs.*'=>['string','distinct','max:261',function($attribute,$value,$fail){if(!ParticipantDetails::validFilter($value,255))$fail('Invalid program filter.');}],
            'years'=>'sometimes|array|list|max:100','years.*'=>['string','distinct','max:38',function($attribute,$value,$fail){if(!ParticipantDetails::validFilter($value,32))$fail('Invalid year filter.');}],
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
        foreach(['schools'=>'r.institution_id','kinds'=>'r.kind','roles'=>'p.role'] as $key=>$column) {
            if($filters[$key])$base->whereIn($column,$filters[$key]);
        }
        foreach(['levels'=>'p.education_level','years'=>'p.year_level','programs'=>'p.program'] as $key=>$column) {
            ParticipantDetails::applyFilters($base,$column,$filters[$key]);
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
            'levels'=>ParticipantDetails::filterOptions($base,'p.education_level'),
            'years'=>ParticipantDetails::filterOptions($base,'p.year_level'),
            'programs'=>ParticipantDetails::filterOptions($base,'p.program'),
        ];
        self::apply($base,$filters);
        $schoolRows=(clone $base)->selectRaw("r.institution_id::text as id, min(r.institution_name_snapshot) as label, count(*) filter (where r.kind='individual') as individual, count(*) filter (where r.kind='bulk') as bulk, count(*) as total")
            ->groupBy('r.institution_id')->orderByDesc('total')->orderBy('label')->orderBy('id')->get()->map(fn($s)=>['id'=>$s->id,'label'=>$s->label,'individual'=>(int)$s->individual,'bulk'=>(int)$s->bulk,'total'=>(int)$s->total])->values();
        $totals=ReportingFacts::counts($base)->first();
        $group=static function($base,string $column){return (clone $base)->selectRaw("$column as label, count(*) as total")->groupBy($column)->orderByDesc('total')->orderBy('label')->get()->map(fn($row)=>['label'=>ParticipantDetails::label($row->label),'total'=>(int)$row->total])->values();};
        return ['filters'=>$filters,'options'=>$options,'schools'=>$schoolRows,'roles'=>$group($base,'p.role'),'levels'=>$group($base,'p.education_level'),'programs'=>$group($base,'p.program'),'years'=>$group($base,'p.year_level'),'totals'=>array_map('intval',(array)$totals)];
    }
}
