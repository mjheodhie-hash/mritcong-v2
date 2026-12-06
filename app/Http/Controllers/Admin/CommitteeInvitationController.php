<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\CommitteeInvitations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

final class CommitteeInvitationController extends Controller
{
    public function index(Request $request, CommitteeInvitations $service)
    {
        $filters=\App\Services\ManagementList::filters($request,['accepted','revoked','expired','pending']);
        $invitations = \App\Services\ManagementList::apply(DB::table('committee_invitations as i')->join('congress_editions as e', 'e.id', '=', 'i.congress_edition_id')
            ->select('i.id','i.full_name','i.email','i.committee_role','i.issued_at','i.expires_at','i.accepted_at','i.revoked_at','e.title as edition_title','e.status as edition_status','e.is_current')
            ->selectSub(DB::table('email_messages')->select('status')->whereColumn('committee_invitation_id','i.id')->orderByDesc('id')->limit(1),'mail_status')
            ->orderByDesc('i.id'),$filters,['i.full_name','i.email','e.title',"replace(i.committee_role::text,'_',' ')"],'i.full_name','i.id',function($q,$s){
                if($s==='accepted') $q->whereNotNull('i.accepted_at');
                else { $q->whereNull('i.accepted_at'); if($s==='revoked') $q->whereNotNull('i.revoked_at'); else $q->whereNull('i.revoked_at')->where('i.expires_at',$s==='expired'?'<=':'>',now()); }
            })->paginate(30)->withQueryString();
        return Inertia::render('admin/committee-invitations', [
            'readiness' => $service->readiness(), 'hours' => CommitteeInvitations::HOURS,
            'editions' => DB::table('congress_editions')->where('status','published')->where('is_current',true)->get(['id','title']),
            'invitations' => $invitations, 'listFilters'=>$filters, 'status' => $request->session()->get('status'),
        ]);
    }

    public function store(Request $request, CommitteeInvitations $service)
    {
        $data = $request->validate([
            'full_name' => ['required','string','max:255'], 'email' => ['required','email:rfc','max:254'],
            'congress_edition_id' => ['required','integer','min:1'], 'committee_role' => ['required','in:registration_committee,competition_committee'],
            'reason' => ['required','string','max:1000'], 'confirm' => ['accepted'], 'current_password' => ['required','string','current_password'],
        ]);
        $service->issue((int) $request->user()->id, $data);
        return to_route('personnel.invitations.index')->with('status','Invitation created. Inspect the email status for delivery progress.');
    }

    public function revoke(Request $request, int $invitation, CommitteeInvitations $service)
    {
        $data = $request->validate(['reason'=>['required','string','max:1000'],'confirm'=>['accepted'],'current_password'=>['required','string','current_password']]);
        $service->revoke((int) $request->user()->id, $invitation, $data['reason']);
        return to_route('personnel.invitations.index')->with('status','Invitation revoked. Its activation link can no longer be used.');
    }

    public function resend(Request $request, int $invitation, CommitteeInvitations $service)
    {
        $data = $request->validate(['reason'=>['required','string','max:1000'],'confirm'=>['accepted'],'current_password'=>['required','string','current_password']]);
        $service->resend((int) $request->user()->id, $invitation, $data['reason']);
        return to_route('personnel.invitations.index')->with('status','Old invitation revoked; replacement invitation created. Check the email status.');
    }
}
