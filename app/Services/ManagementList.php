<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;

final class ManagementList
{
    public static function filters(Request $request, array $statuses): array
    {
        $search=($request->query('list_search')??'');
        $status=($request->query('list_status')??'');
        $sort=($request->query('list_sort')??'original');
        abort_unless(is_string($search)&&mb_strlen($search)<=150&&is_string($status)&&($status===''||in_array($status,$statuses,true))&&is_string($sort)&&in_array($sort,['original','asc','desc'],true),422,'Invalid list filter.');
        return ['list_search'=>trim($search),'list_status'=>$status,'list_sort'=>$sort];
    }

    // Column expressions are supplied only by the controller, never by a request.
    public static function apply(Builder $query,array $filters,array $columns,string $name,string $id,callable $status,?callable $extra=null): Builder
    {
        if ($filters['list_search']!=='') {
            $needle=mb_strtolower($filters['list_search']);
            $query->where(function(Builder $q)use($columns,$needle,$extra){
                foreach($columns as $column) $q->orWhereRaw("strpos(lower(coalesce(($column)::text,'')), ?) > 0",[$needle]);
                if($extra) $extra($q,$needle);
            });
        }
        if($filters['list_status']!=='') $status($query,$filters['list_status']);
        if($filters['list_sort']!=='original') $query->reorder()->orderByRaw("lower(coalesce(($name)::text,'')) ".$filters['list_sort'])->orderBy($id);
        return $query;
    }
}
