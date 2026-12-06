<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\PersonnelManagement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

final class PersonnelManagementController extends Controller
{
    public function index(Request $request)
    {
        $filters=\App\Services\ManagementList::filters($request,['active','inactive']);
        $people = \App\Services\ManagementList::apply(DB::table('users')->where('account_type', 'committee')->orderBy('name')->orderBy('id'),$filters,['users.name','users.email'],'users.name','users.id',fn($q,$s)=>$q->where('users.is_active',$s==='active'),fn($q,$needle)=>$q->orWhereExists(DB::table('edition_memberships as em')->whereColumn('em.user_id','users.id')->whereRaw("strpos(lower(replace(em.committee_role::text,'_',' ')), ?) > 0",[$needle])))
            ->paginate(30, ['id', 'name', 'email', 'is_active', 'email_verified_at', 'deactivated_at', 'last_login_at', 'session_generation'])->withQueryString();
        $memberships = DB::table('edition_memberships as m')->join('congress_editions as e', 'e.id', '=', 'm.congress_edition_id')
            ->whereIn('m.user_id', $people->getCollection()->pluck('id'))->orderByDesc('e.edition_number')->orderBy('m.committee_role')
            ->get(['m.id', 'm.user_id', 'm.congress_edition_id', 'm.committee_role', 'm.is_active', 'm.activated_at', 'm.deactivated_at', 'e.title as edition_title', 'e.status as edition_status', 'e.is_current'])->groupBy('user_id');
        $people->through(fn ($person) => [...(array) $person, 'memberships' => $memberships->get($person->id, collect())->values()]);
        return Inertia::render('admin/personnel-management', [
            'personnel' => $people, 'listFilters'=>$filters,
            'currentEdition' => DB::table('congress_editions')->where('status', 'published')->where('is_current', true)->first(['id', 'title']),
            'admin' => DB::table('users')->where('id', $request->user()->id)->first(['id', 'name', 'email', 'is_active', 'email_verified_at', 'session_generation']),
            'archivedAdministrators' => DB::table('users')->where('account_type', 'super_admin')->where('is_active', false)->orderByDesc('deactivated_at')->get(['id', 'name', 'email', 'email_verified_at', 'deactivated_at', 'session_generation']),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function transfer(Request $request, int $personnel, PersonnelManagement $service)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000'], 'confirm' => ['accepted'],
            'current_password' => ['required', 'string', 'max:128', 'current_password'], 'generation' => ['required', 'integer', 'min:0'],
            'admin_generation' => ['required', 'integer', 'min:0']]);
        $service->transferAdministrator((int) $request->user()->id, $personnel, $data);
        \Illuminate\Support\Facades\Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return to_route('login')->with('status', 'Administrator access transferred. The new administrator must sign in.');
    }

    public function change(Request $request, int $personnel, string $action, PersonnelManagement $service)
    {
        $rules = ['reason' => ['required', 'string', 'max:1000'], 'confirm' => ['accepted'],
            'current_password' => ['required', 'string', 'max:128', 'current_password'], 'generation' => ['required', 'integer', 'min:0']];
        if (in_array($action, ['assign', 'revoke-membership'], true)) {
            $rules += ['congress_edition_id' => ['required', 'integer', 'min:1'], 'committee_role' => ['required', 'in:registration_committee,competition_committee']];
        }
        $service->change((int) $request->user()->id, $personnel, $action, $request->validate($rules));
        return to_route('admin.personnel.index')->with('status', 'Personnel access updated. Affected sessions have been invalidated.');
    }
}
