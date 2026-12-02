import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';

type Role = 'registration_committee' | 'competition_committee';
type Action = 'deactivate' | 'restore' | 'revoke-sessions' | 'assign' | 'revoke-membership';
type Membership = { id: number; congress_edition_id: number; committee_role: Role; is_active: boolean; edition_title: string; edition_status: string; is_current: boolean; activated_at: string | null; deactivated_at: string | null };
type Person = { id: number; name: string; email: string; is_active: boolean; email_verified_at: string | null; deactivated_at: string | null; last_login_at: string | null; session_generation: number; memberships: Membership[] };
type Props = { personnel: { data: Person[]; total: number; prev_page_url: string | null; next_page_url: string | null }; currentEdition: { id: number; title: string } | null; admin: { id: number; name: string; email: string; is_active: boolean; email_verified_at: string | null }; status?: string };
const base = '/admin/personnel';
const panel = 'rounded-xl border border-slate-200 bg-white p-5';
const field = 'mt-1 block w-full rounded-md border border-slate-300 bg-white p-2 text-[#032902]';
const button = 'rounded-md border border-slate-300 px-3 py-2 text-sm font-medium disabled:opacity-50';
const roles: Record<Role, string> = { registration_committee: 'Registration Committee', competition_committee: 'Competition Committee' };
const labels: Record<Action, string> = { deactivate: 'Deactivate account', restore: 'Restore account', 'revoke-sessions': 'Revoke sessions', assign: 'Assign or change committee', 'revoke-membership': 'Revoke committee assignment' };
const descriptions: Record<Action, string> = { deactivate: 'Blocks sign-in and revokes non-archived assignments. Historical records remain.', restore: 'Restores the verified account only. A separate assignment is required for operational access.', 'revoke-sessions': 'Ends existing authenticated sessions. The user may sign in again with their valid credentials.', assign: 'Grants the selected current-edition role and retires any other role for that edition. Existing sessions are invalidated.', 'revoke-membership': 'Revokes the selected current-edition role without deleting historical records.' };
function date(value: string | null) { return value ? new Date(value).toLocaleString('en-PH', { timeZone: 'Asia/Manila' }) + ' PHT' : 'Not recorded'; }
export default function PersonnelManagement({ personnel, currentEdition, admin, status }: Props) {
    const [selected, setSelected] = useState<{ person: Person; action: Action } | null>(null);
    const form = useForm({ generation: 0, congress_edition_id: '', committee_role: 'registration_committee' as Role, reason: '', current_password: '', confirm: false });
    function begin(person: Person, action: Action, role: Role = 'registration_committee') {
        form.clearErrors(); form.setData({ generation: person.session_generation, congress_edition_id: currentEdition?.id.toString() ?? '', committee_role: role, reason: '', current_password: '', confirm: false });
        setSelected({ person, action });
    }
    function cancel() { form.reset(); form.clearErrors(); setSelected(null); }
    function submit(event: FormEvent) {
        event.preventDefault(); if (!selected) return;
        form.post(`${base}/${selected.person.id}/${selected.action}`, { preserveScroll: true, onSuccess: cancel, onFinish: () => form.reset('current_password', 'confirm') });
    }
    return <><Head title="Personnel Management"/><div className="min-h-full space-y-5 bg-[#f5f7f2] p-6 text-[#032902]">
        <header><p className="text-xs font-semibold tracking-widest text-[#1c8c02]">PERSONNEL ADMINISTRATION</p><h1 className="text-2xl font-bold">Personnel Management</h1><p className="text-sm text-slate-600">Manage existing accounts, edition assignments and sessions. All security changes require your current password and an audit reason.</p><Link href="/admin/committee-invitations" className="mt-2 inline-block text-sm font-semibold text-green-700 underline">Committee Invitations</Link></header>
        {status && <p role="status" className={panel}>{status}</p>}
        <section className={panel}><h2 className="font-semibold">Super Administrator</h2><p className="mt-2">{admin.name}</p><p className="break-all text-sm text-slate-600">{admin.email}</p><p className="mt-2 text-sm">Protected account · {admin.is_active ? 'Active' : 'Inactive'} · {admin.email_verified_at ? 'Email verified' : 'Email not verified'}</p><p className="mt-1 text-sm text-slate-600">This module cannot modify or deactivate the Super Administrator.</p></section>
        <section className={panel}><h2 className="font-semibold">Current congress edition</h2><p className="mt-2">{currentEdition?.title ?? 'No published current edition'}</p>{!currentEdition && <p className="text-sm text-slate-600">Committee assignment is unavailable until a current congress is authorized and published.</p>}</section>
        <section className={panel}><h2 className="text-lg font-semibold">Committee personnel ({personnel.total})</h2>
            {personnel.data.length === 0 ? <p className="mt-4 text-sm text-slate-600">No committee personnel accounts recorded. Use Committee Invitations to invite authorized personnel when issuance is ready.</p> : <div className="mt-4 space-y-4">{personnel.data.map(person => <article key={person.id} className="rounded-lg border p-4"><div className="flex flex-wrap justify-between gap-2"><div><strong>{person.name}</strong><p className="break-all text-sm">{person.email}</p><p className="text-sm text-slate-600">Last login: {date(person.last_login_at)}</p></div><p className="text-sm font-medium">{person.is_active ? 'Active' : 'Inactive'} · {person.email_verified_at ? 'Verified' : 'Unverified'}</p></div>
                <div className="mt-3 flex flex-wrap gap-2"><button className={button} onClick={() => begin(person, person.is_active ? 'deactivate' : 'restore')} disabled={!!selected || (!person.is_active && !person.email_verified_at)}>{person.is_active ? 'Deactivate account' : 'Restore account'}</button><button className={button} disabled={!!selected} onClick={() => begin(person, 'revoke-sessions')}>Revoke sessions</button>{currentEdition && person.is_active && person.email_verified_at && <button className={button} disabled={!!selected} onClick={() => begin(person, 'assign')}>Assign or change committee</button>}</div>
                <h3 className="mt-4 text-sm font-semibold">Edition assignments</h3>{person.memberships.length === 0 && <p className="text-sm text-slate-600">No assignments recorded.</p>}
                {person.memberships.map(m => <div key={m.id} className="mt-2 flex flex-wrap items-center justify-between gap-2 rounded-md bg-slate-50 p-3 text-sm"><div><p className="font-medium">{roles[m.committee_role]} · {m.edition_title}</p><p className="text-slate-600">{m.edition_status === 'archived' ? 'Historical · no operational access' : m.is_active ? 'Active assignment' : 'Inactive assignment'} · Activated: {date(m.activated_at)}</p></div>{m.is_active && m.is_current && m.edition_status === 'published' && <button className={button} disabled={!!selected} onClick={() => begin(person, 'revoke-membership', m.committee_role)}>Revoke assignment</button>}</div>)}
            </article>)}</div>}
            <div className="mt-4 flex gap-4 text-sm">{personnel.prev_page_url && <Link className="underline" href={personnel.prev_page_url}>Previous</Link>}{personnel.next_page_url && <Link className="underline" href={personnel.next_page_url}>Next</Link>}</div>
        </section>
        {selected && <section className={panel} aria-label="Confirm personnel action"><h2 className="text-lg font-semibold">{labels[selected.action]} — {selected.person.name}</h2><p className="text-sm text-slate-600">{descriptions[selected.action]}</p><form onSubmit={submit} className="mt-3 space-y-3">
            {selected.action === 'assign' && <label className="block">Committee<select className={field} value={form.data.committee_role} onChange={e => form.setData('committee_role', e.target.value as Role)}><option value="registration_committee">Registration Committee</option><option value="competition_committee">Competition Committee</option></select></label>}
            {selected.action === 'revoke-membership' && <p className="text-sm">Selected role: {roles[form.data.committee_role]}</p>}
            <label className="block">Reason for change<textarea required maxLength={1000} className={field} value={form.data.reason} onChange={e => form.setData('reason', e.target.value)}/></label>
            <label className="block">Current MRITCONG password<input required type="password" autoComplete="current-password" className={field} value={form.data.current_password} onChange={e => form.setData('current_password', e.target.value)}/></label>
            <label className="block text-sm"><input type="checkbox" required checked={form.data.confirm} onChange={e => form.setData('confirm', e.target.checked)}/> I confirm that this personnel action is authorized.</label>
            {Object.values(form.errors).map((error, i) => <p key={i} role="alert" className="text-sm text-red-700">{error}</p>)}
            <div className="flex gap-3"><button disabled={form.processing} className="rounded-md bg-[#1c8c02] px-4 py-2 font-semibold text-white disabled:opacity-50">Confirm action</button><button type="button" disabled={form.processing} className={button} onClick={cancel}>Cancel</button></div>
        </form></section>}
    </div></>;
}
PersonnelManagement.layout = { breadcrumbs: [{ title: 'Personnel Management', href: base }] };
