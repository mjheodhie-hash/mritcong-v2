<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class AuditLogController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->can('mritcong.admin'), 403);

        return $this->render($request);
    }

    public function committee(Request $request)
    {
        $edition = DB::table('congress_editions')->where('status', 'published')->where('is_current', true)->value('id');
        $user = $request->user();
        abort_unless($edition && $user->account_type?->value === 'committee', 403);
        $roles = array_values(array_filter(['registration_committee', 'competition_committee'], fn ($role) =>
            $user->can('mritcong.'.($role === 'registration_committee' ? 'registration.manage' : 'competition.manage'), $edition)));
        abort_unless(count($roles) === 1, 403);

        return $this->render($request, (int) $edition, $roles[0]);
    }

    private function render(Request $request, ?int $edition = null, ?string $role = null)
    {
        $v = $request->validate(['search'=>'nullable|string|max:100','module'=>'nullable|string|max:100','edition'=>'nullable|integer|min:1','page'=>'nullable|integer|min:1']);
        // Build one base scope for rows, counts, pagination and module filters.
        $scope = DB::table('audit_logs as a');
        if ($role !== null) {
            abort_if(isset($v['edition']) && (int) $v['edition'] !== $edition, 403);
            $scope->whereExists(function ($q) use ($request, $role, $edition) {
                $q->selectRaw('1')->from('edition_memberships as viewer')
                    ->join('congress_editions as current', 'current.id', '=', 'viewer.congress_edition_id')
                    ->join('users as viewer_user', 'viewer_user.id', '=', 'viewer.user_id')
                    ->where('viewer.user_id', $request->user()->id)->where('viewer.congress_edition_id', $edition)
                    ->where('viewer.committee_role', $role)->where('viewer.is_active', true)
                    ->where('current.is_current', true)->where('current.status', 'published')
                    ->where('viewer_user.is_active', true)->where('viewer_user.account_type', 'committee')->whereNotNull('viewer_user.email_verified_at');
            });
            $scope->where('a.congress_edition_id', $edition)->where('a.actor_type', 'personnel')
                ->whereNotNull('a.actor_user_id')->where(function ($q) use ($role) {
                    $q->where('a.actor_role', $role)
                        ->orWhere(function ($legacy) use ($role) {
                            // Generic legacy roles are visible only with one provable
                            // historical assignment. Null roles are never guessed.
                            $legacy->where('a.actor_role', 'committee')->whereRaw(
                                "(SELECT CASE WHEN count(DISTINCT m.committee_role) = 1 THEN min(m.committee_role::text) END FROM edition_memberships m WHERE m.user_id=a.actor_user_id AND m.congress_edition_id=a.congress_edition_id AND m.activated_at<=a.occurred_at AND (m.deactivated_at IS NULL OR m.deactivated_at>a.occurred_at)) = ?", [$role]);
                        });
                });
            // Fail closed for legacy records outside the committee's own activities.
            $scope->whereIn('a.module', $role === 'registration_committee'
                ? ['registration', 'attendance', 'evaluation', 'certificates', 'editions'] : ['competition']);
        }
        $q = (clone $scope)->leftJoin('users as u','u.id','=','a.actor_user_id')->leftJoin('congress_editions as e','e.id','=','a.congress_edition_id');
        if (filled($v['module']??null)) $q->where('a.module',$v['module']);
        if ($role === null && filled($v['edition']??null)) $q->where('a.congress_edition_id',$v['edition']);
        if (filled($v['search']??null)) {
            $needle='%'.trim($v['search']).'%';
            $q->where(fn($w)=>$w->where('a.action','ilike',$needle)->orWhere('a.module','ilike',$needle)->orWhere('u.name','ilike',$needle));
        }
        // Free-form reasons, metadata, evidence and raw snapshots can contain private data.
        return Inertia::render('admin/audit-logs', [
            'path'=>$role === null ? '/admin/audit-logs' : '/manage/audit-logs',
            'committeeRole'=>$role,
            'filters'=>['search'=>$v['search']??'','module'=>$v['module']??'','edition'=>$role === null ? (string)($v['edition']??'') : ''],
            'modules'=>(clone $scope)->distinct()->orderBy('a.module')->pluck('a.module'),
            'editions'=>$role === null ? DB::table('congress_editions')->orderByDesc('congress_date')->get(['id','title']) : [],
            'rows'=>$q->orderByDesc('a.occurred_at')->orderByDesc('a.id')->paginate(25, [
                'a.id','a.occurred_at','a.action','a.module','a.actor_type',
                DB::raw("CASE WHEN a.actor_role = 'committee' THEN COALESCE((SELECT CASE WHEN count(DISTINCT m.committee_role) = 1 THEN min(m.committee_role::text) END FROM edition_memberships m WHERE m.user_id=a.actor_user_id AND m.congress_edition_id=a.congress_edition_id AND m.activated_at<=a.occurred_at AND (m.deactivated_at IS NULL OR m.deactivated_at>a.occurred_at)),a.actor_role) ELSE a.actor_role END AS actor_role"),
                'a.result','a.subject_type','a.subject_id','u.name as actor','e.title as edition'
            ])->withQueryString(),
        ]);
    }
}
