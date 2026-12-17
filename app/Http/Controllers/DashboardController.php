<?php

namespace App\Http\Controllers;

use App\Services\WorkspaceContext;
use App\Services\ReportingFacts;
use App\Services\CompetitionReportScope;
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
                $active = ReportingFacts::approved($id);
                $present = (clone $active)->whereExists(ReportingFacts::attendance()->selectRaw('1'))->count();
                $history[] = ['id' => $id, 'title' => $edition['title'], 'approved' => $active->count(), 'present' => $present, 'institutions' => (clone $active)->distinct()->count('r.institution_id'), 'competitionEntries' => DB::table('competition_registrations')->where('congress_edition_id', $id)->where('status', 'approved')->count()];
            }
            $messages = DB::table('email_messages')->whereIn('kind', ['registration_approved', 'certificate_issued']);
            $counts = (clone $messages)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
            $delivery = ['ready' => app(\App\Services\CongressDelivery::class)->ready(), 'enabled' => config('mritcong-delivery.enabled') === true, 'counts' => []];
            foreach (['pending', 'sending', 'accepted', 'uncertain', 'failed', 'cancelled'] as $status) $delivery['counts'][$status] = (int) ($counts[$status] ?? 0);
        }
        $registrationMetrics = $competitionMetrics = $registrationCharts = $competitionCharts = $attendeeAnalytics = null;
        if ($edition = $workspace['currentCongress']) {
            $id=$edition['id'];
            if ($request->user()->can('mritcong.registration.reports',$id)) {
                $attendeeAnalytics=app(\App\Services\AttendeeAnalytics::class)->build($request,(int)$id);
                $r=ReportingFacts::registrations((int)$id);
                $p=ReportingFacts::approved((int)$id);
                $statuses=(clone $r)->select('kind','status')->selectRaw('count(*) as total')->groupBy('kind','status')->orderBy('kind')->orderBy('status')->get()->map(fn($row)=>['kind'=>$row->kind,'status'=>$row->status,'total'=>(int)$row->total])->values();
                // One grouped aggregate replaces repeated per-metric scans. Totals and charts use the same rows.
                $byKind=ReportingFacts::counts($p)->addSelect('r.kind')->groupBy('r.kind')->get()->keyBy('kind');
                $stages=collect(['individual','bulk'])->map(fn($kind)=>['kind'=>$kind,
                    'approved'=>(int)($byKind[$kind]->approved??0),'present'=>(int)($byKind[$kind]->present??0),
                    'evaluated'=>(int)($byKind[$kind]->evaluated??0),'issued'=>(int)($byKind[$kind]->issued??0)])->values();
                $registrationMetrics=['registrations'=>$statuses->sum('total'),'pending'=>$statuses->whereIn('status',['pending','on_hold'])->sum('total'),
                    'approvedAttendees'=>$stages->sum('approved'),'present'=>$stages->sum('present'),'evaluated'=>$stages->sum('evaluated'),
                    'certificates'=>$stages->sum('issued'),
                    'verifiedCentavos'=>(int)DB::table('payment_allocations as a')->join('payment_transactions as t','t.id','=','a.payment_transaction_id')->where('a.congress_edition_id',$id)->whereNull('a.reversed_at')->where('t.status','verified')->sum('a.amount_centavos')];
                $registrationCharts = [
                    'statuses' => $statuses,
                    'roles' => (clone $p)->select('r.kind','p.role')->selectRaw('count(*) as total')->groupBy('r.kind','p.role')->get()->map(fn($row)=>['kind'=>$row->kind,'role'=>$row->role,'total'=>(int)$row->total])->values(),
                    'stages' => $stages,
                ];
            }
            if ($request->user()->can('mritcong.competition.reports',$id)) {
                $c=DB::table('competition_registrations')->where('congress_edition_id',$id);
                $approvedPeople=DB::table('competition_members as m')->join('competition_registrations as cr','cr.id','=','m.competition_registration_id')->join('participants as p','p.id','=','m.participant_id')->join('registrations as r','r.id','=','p.registration_id')->where('cr.congress_edition_id',$id)->where('r.congress_edition_id',$id)->where('cr.status','approved')->where('r.status','approved')->whereNull('m.removed_at')->where('m.member_role','contestant')->where('p.status','active')->whereRaw('(NOT p.bulk_verification_required OR p.bulk_email_verified_at IS NOT NULL)')->whereColumn('p.occupant_version','m.occupant_version');
                $competitionMetrics=['approvedParticipants'=>(clone $approvedPeople)->distinct()->count('p.id'),'entries'=>(clone $c)->count(),'pending'=>(clone $c)->whereIn('status',['pending','on_hold'])->count(),'approved'=>(clone $c)->where('status','approved')->count()];
                $entries=DB::table('competition_registrations as cr')->join('competition_versions as v','v.id','=','cr.competition_version_id')->where('cr.congress_edition_id',$id);
                $competitionFilters=CompetitionReportScope::filters($request);
                $competitionOptions=[
                    'contests'=>(clone $entries)->selectRaw('cr.competition_id::text as value, min(v.title) as label')->groupBy('cr.competition_id')->orderBy('label')->orderBy('value')->get(),
                    'schools'=>(clone $entries)->selectRaw('cr.institution_id::text as value, min(cr.institution_name_snapshot) as label')->groupBy('cr.institution_id')->orderBy('label')->orderBy('value')->get(),
                ];
                CompetitionReportScope::apply($entries,$competitionFilters,'cr');
                $byContest=(clone $entries)->selectRaw('cr.competition_id, min(v.title) as title, count(*) as total')->groupBy('cr.competition_id')->orderByDesc('total')->orderBy('title')->orderBy('cr.competition_id')->get();
                $competitionCharts=[
                    'approvedByContest'=>(clone $approvedPeople)->whereIn('cr.id',(clone $entries)->select('cr.id'))->selectRaw('cr.competition_id as id, count(distinct p.id) as total')->groupBy('cr.competition_id')->get()->map(fn($row)=>['id'=>(int)$row->id,'total'=>(int)$row->total])->values(), 'contestCategories'=>DB::table('competition_versions as v')->join('competitions as c','c.id','=','v.competition_id')->where('v.congress_edition_id',$id)->where('c.congress_edition_id',$id)->where('c.is_active',true)->where('v.status','published')->when($competitionFilters['comp_contests'],fn($q,$values)=>$q->whereIn('v.competition_id',$values))->orderBy('v.title')->get(['v.competition_id as id','v.title as label'])->map(fn($row)=>['id'=>(int)$row->id,'label'=>$row->label])->values(), 'contestStatuses'=>(clone $entries)->selectRaw('cr.competition_id, min(v.title) as title, cr.status, count(*) as total')->groupBy('cr.competition_id','cr.status')->orderBy('title')->orderBy('cr.status')->get()->map(fn($row)=>['id'=>(int)$row->competition_id,'label'=>$row->title,'status'=>$row->status,'total'=>(int)$row->total])->values(), 'filters'=>$competitionFilters,'options'=>$competitionOptions,'matching'=>(clone $entries)->count(),
                    'statuses'=>(clone $entries)->select('cr.status')->selectRaw('count(*) as total')->groupBy('cr.status')->get()->map(fn($row)=>['status'=>$row->status,'total'=>(int)$row->total])->values(),
                    'contests'=>$byContest->take(8)->map(fn($row)=>['label'=>$row->title,'total'=>(int)$row->total])->values(),
                    'remainingContests'=>(int)$byContest->skip(8)->sum('total'),
                    'allContests'=>$byContest->map(fn($row)=>['label'=>$row->title,'total'=>(int)$row->total])->values(),
                    'formats'=>(clone $entries)->select('v.format')->selectRaw('count(*) as total')->groupBy('v.format')->get()->map(fn($row)=>['label'=>$row->format,'total'=>(int)$row->total])->values(),
                    'members'=>DB::table('competition_members as m')->join('competition_registrations as cr','cr.id','=','m.competition_registration_id')->join('participants as p','p.id','=','m.participant_id')->join('registrations as r','r.id','=','p.registration_id')->whereIn('cr.id',(clone $entries)->select('cr.id'))->where('cr.congress_edition_id',$id)->where('r.congress_edition_id',$id)->where('cr.status','approved')->where('r.status','approved')->whereNull('m.removed_at')->where('p.status','active')->whereRaw('(NOT p.bulk_verification_required OR p.bulk_email_verified_at IS NOT NULL)')->whereColumn('p.occupant_version','m.occupant_version')->select('m.member_role')->selectRaw('count(*) as total')->groupBy('m.member_role')->get()->map(fn($row)=>['label'=>$row->member_role,'total'=>(int)$row->total])->values(),
                ];
            }
        }
        return Inertia::render('dashboard', ['workspace' => $workspace, 'stats' => $stats, 'recentCongresses' => $recent,'registrationMetrics'=>$registrationMetrics,'competitionMetrics'=>$competitionMetrics,'history'=>$history,'delivery'=>$delivery,'registrationCharts'=>$registrationCharts,'attendeeAnalytics'=>$attendeeAnalytics,'competitionCharts'=>$competitionCharts,'institutionRequestCount'=>$workspace['role']==='system_administrator'?DB::table('institutions')->where('is_active',false)->whereNotNull('directory_requested_at')->count():0]);
    }
}
