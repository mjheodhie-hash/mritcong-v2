<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Canonical read-model predicates. Callers use participants p and registrations r.
 *  Current occupant, registration and edition must agree through the entire chain.
 */
final class ReportingFacts
{
    public static function registrations(int $edition): Builder
    {
        return DB::table('registrations')->where('congress_edition_id', $edition);
    }

    public static function approved(int $edition): Builder
    {
        return DB::table('participants as p')->join('registrations as r', 'r.id', '=', 'p.registration_id')
            ->where('r.congress_edition_id', $edition)->where('r.status', 'approved')->where('p.status', 'active')->whereRaw('(NOT p.bulk_verification_required OR p.bulk_email_verified_at IS NOT NULL)');
    }

    private static function occupant(Builder $query, string $alias): Builder
    {
        return $query->whereColumn($alias.'.participant_id', 'p.id')
            ->whereColumn($alias.'.registration_id', 'r.id')
            ->whereColumn($alias.'.congress_edition_id', 'r.congress_edition_id')
            ->whereColumn($alias.'.occupant_version', 'p.occupant_version');
    }

    public static function attendance(): Builder
    {
        return self::occupant(DB::table('attendance_records as a'), 'a')->whereNull('a.voided_at');
    }

    public static function evaluation(): Builder
    {
        $query = DB::table('evaluation_submissions as s')->join('attendance_records as a', 'a.id', '=', 's.attendance_record_id');
        return self::occupant(self::occupant($query, 's'), 'a')->whereNull('s.voided_at')->whereNull('a.voided_at');
    }

    public static function certificate(): Builder
    {
        $query = DB::table('certificates as c')->join('evaluation_submissions as s','s.id','=','c.evaluation_submission_id')
            ->join('attendance_records as a','a.id','=','s.attendance_record_id');
        return self::occupant(self::occupant(self::occupant($query, 'c'), 's'), 'a')
            ->where('c.status','issued')->whereNull('c.revoked_at')->whereNull('s.voided_at')->whereNull('a.voided_at');
    }

    public static function counts(Builder $base): Builder
    {
        $base = (clone $base)->selectRaw('count(*) as approved');
        foreach (['present'=>self::attendance(),'evaluated'=>self::evaluation(),'issued'=>self::certificate()] as $key=>$query) {
            $query->selectRaw('1');
            $base->selectRaw('count(*) filter (where exists ('.$query->toSql().')) as '.$key, $query->getBindings());
        }
        return $base;
    }
}
