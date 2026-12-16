<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/** Dashboard and competition report use identical bounded filters and saved versions. */
final class CompetitionReportScope
{
    public static function filters(Request $request): array
    {
        $validator=Validator::make($request->query(),[
            'comp_contests'=>'sometimes|array|list|max:100','comp_contests.*'=>'integer|distinct|min:1',
            'comp_schools'=>'sometimes|array|list|max:100','comp_schools.*'=>'integer|distinct|min:1',
            'comp_statuses'=>'sometimes|array|list|max:5','comp_statuses.*'=>'distinct|in:pending,on_hold,approved,rejected,cancelled',
            'comp_formats'=>'sometimes|array|list|max:2','comp_formats.*'=>'distinct|in:individual,team',
        ]);
        abort_if($validator->fails(),422,'Invalid competition filters.');
        $filters=$validator->validated()+['comp_contests'=>[],'comp_schools'=>[],'comp_statuses'=>[],'comp_formats'=>[]];
        foreach(['comp_contests','comp_schools'] as $key)$filters[$key]=array_map('strval',$filters[$key]);
        return $filters;
    }

    public static function apply(Builder $query, array $filters, string $alias): void
    {
        // Aliases are chosen by source code only, never request values.
        foreach(['comp_contests'=>$alias.'.competition_id','comp_schools'=>$alias.'.institution_id','comp_statuses'=>$alias.'.status','comp_formats'=>'v.format'] as $key=>$column) {
            if($filters[$key])$query->whereIn($column,$filters[$key]);
        }
    }
}
