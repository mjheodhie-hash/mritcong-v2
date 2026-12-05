<?php

namespace App\Http\Controllers;

use App\Services\WorkspaceContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final class DashboardController extends Controller
{
    public function __invoke(Request $request, WorkspaceContext $context): Response
    {
        $workspace = $context->forUser($request->user());
        abort_unless($workspace, 403);
        $stats = null;
        $recent = [];
        $history = [];
        $delivery = null;
        if ($workspace['role'] === 'system_administrator') {
            $stats = [
                'totalCongresses' => DB::table('congress_editions')->where('slug', 'not like', 'qa-%')->count(),
                'pastCongresses' => DB::table('congress_editions')->where('slug', 'not like', 'qa-%')->where('status', 'archived')->count(),
                'activeCongresses' => DB::table('congress_editions')->where('slug', 'not like', 'qa-%')->where('status', 'published')->where('is_current', true)->count(),
                'committeeAccounts' => DB::table('users')->where('account_type', 'committee')->where('is_active', true)->count(),
            ];
            $recent = DB::table('congress_editions')->where('slug', 'not like', 'qa-%')->where('status', 'archived')
                ->orderByRaw("COALESCE(congress_date, (legacy_date_range->>'end_date')::date, (legacy_date_range->>'start_date')::date) DESC NULLS LAST")->orderByDesc('edition_number')->limit(5)
                ->get(['id', 'title', 'congress_date', 'legacy_date_range', 'venue'])->map(fn ($edition) => [
                    'id' => (int) $edition->id, 'title' => $edition->title,
                    'congress_date' => $edition->congress_date, 'legacy_date_range' => $edition->legacy_date_range ? json_decode($edition->legacy_date_range, true, 512, JSON_THROW_ON_ERROR) : null, 'venue' => $edition->venue,
                ])->values();
        }
        if ($workspace['role'] === 'system_administrator') {
            foreach ($recent as $edition) {
                $id = $edition['id'];
                $active = DB::table('participants as p')->join('registrations as r', 'r.id', '=', 'p.registration_id')->where('r.congress_edition_id', $id)->where('r.status', 'approved')->where('p.status', 'active');
                $present = (clone $active)->whereExists(fn ($q) => $q->selectRaw('1')->from('attendance_records as a')->whereColumn('a.participant_id', 'p.id')->whereColumn('a.occupant_version', 'p.occupant_version')->whereNull('a.voided_at'))->count();
                $history[] = ['id' => $id, 'title' => $edition['title'], 'approved' => $active->count(), 'present' => $present, 'institutions' => (clone $active)->distinct()->count('r.institution_id'), 'competitionEntries' => DB::table('competition_registrations')->where('congress_edition_id', $id)->where('status', 'approved')->count()];
            }
            $messages = DB::table('email_messages')->whereIn('kind', ['registration_approved', 'certificate_issued']);
            $counts = (clone $messages)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
            $delivery = ['ready' => app(\App\Services\CongressDelivery::class)->ready(), 'enabled' => config('mritcong-delivery.enabled') === true, 'counts' => []];
            foreach (['pending', 'sending', 'accepted', 'uncertain', 'failed', 'cancelled'] as $status) $delivery['counts'][$status] = (int) ($counts[$status] ?? 0);
        }
        $registrationMetrics = $competitionMetrics = null;
        if ($edition = $workspace['currentCongress']) {
            $id=$edition['id'];
            if ($request->user()->can('mritcong.registration.reports',$id)) {
                $r=DB::table('registrations')->where('congress_edition_id',$id);
                $p=DB::table('participants as p')->join('registrations as r','r.id','=','p.registration_id')->where('r.congress_edition_id',$id)->where('r.status','approved')->where('p.status','active');
                $present=(clone $p)->whereExists(fn($q)=>$q->selectRaw('1')->from('attendance_records as a')->whereColumn('a.participant_id','p.id')->whereColumn('a.occupant_version','p.occupant_version')->whereNull('a.voided_at'));
                $evaluated=(clone $present)->whereExists(fn($q)=>$q->selectRaw('1')->from('evaluation_submissions as s')->whereColumn('s.participant_id','p.id')->whereColumn('s.occupant_version','p.occupant_version')->whereNull('s.voided_at'));
                $registrationMetrics=['registrations'=>(clone $r)->count(),'pending'=>(clone $r)->whereIn('status',['pending','on_hold'])->count(),
                    'approvedAttendees'=>$p->count(),'present'=>$present->count(),'evaluated'=>$evaluated->count(),
                    'certificates'=>(clone $evaluated)->whereExists(fn($q)=>$q->selectRaw('1')->from('certificates as c')->whereColumn('c.participant_id','p.id')->whereColumn('c.occupant_version','p.occupant_version')->where('c.status','issued')->whereNull('c.revoked_at')->whereExists(fn($s)=>$s->selectRaw('1')->from('evaluation_submissions as es')->join('attendance_records as ar','ar.id','=','es.attendance_record_id')->whereColumn('es.id','c.evaluation_submission_id')->whereColumn('es.participant_id','p.id')->whereColumn('es.occupant_version','p.occupant_version')->whereColumn('ar.occupant_version','p.occupant_version')->whereNull('es.voided_at')->whereNull('ar.voided_at')))->count(),
                    'verifiedCentavos'=>(int)DB::table('payment_allocations as a')->join('payment_transactions as t','t.id','=','a.payment_transaction_id')->where('a.congress_edition_id',$id)->whereNull('a.reversed_at')->where('t.status','verified')->sum('a.amount_centavos')];
            }
            if ($request->user()->can('mritcong.competition.reports',$id)) {
                $c=DB::table('competition_registrations')->where('congress_edition_id',$id);
                $competitionMetrics=['entries'=>(clone $c)->count(),'pending'=>(clone $c)->whereIn('status',['pending','on_hold'])->count(),'approved'=>(clone $c)->where('status','approved')->count()];
            }
        }
        return Inertia::render('dashboard', ['workspace' => $workspace, 'stats' => $stats, 'recentCongresses' => $recent,'registrationMetrics'=>$registrationMetrics,'competitionMetrics'=>$competitionMetrics,'history'=>$history,'delivery'=>$delivery]);
    }
}
