import { Head, Link, useForm } from '@inertiajs/react';
import { QuestionEditor, type Question } from '@/components/registration-questions';
import type { FormEvent } from 'react';
import PolicyDocument from '@/components/policy-document';

const base = '/admin/congress-editions';
const switches = {
    public_individual_enabled: 'Public individual registration', public_bulk_enabled: 'Public bulk registration', public_competition_enabled: 'Public competition registration',
    internal_participant_enabled: 'Internal participant registration (individual and bulk)', internal_competition_enabled: 'Internal competition registration', walk_in_enabled: 'Walk-in registration', allow_other_institutions: 'Allow other institutions',
    early_bird_enabled: 'Early-bird pricing', bulk_promo_enabled: 'Bulk promotion', early_bird_bulk_promo_stackable: 'Combine early bird and bulk promotion',
    individual_substitution_enabled: 'Individual substitutions', bulk_substitution_enabled: 'Bulk substitutions', payment_resubmission_enabled: 'Payment resubmission',
    evaluation_enabled: 'Evaluation', certificate_generation_enabled: 'Certificate generation', certificate_delivery_enabled: 'Certificate delivery', approval_email_enabled: 'Registration and competition decision emails',
} as const;
type SwitchKey = keyof typeof switches;
const textFields = {
    regular_fee: 'Regular fee (PHP)', early_bird_fee: 'Early-bird fee (PHP)', minimum_bulk_size: 'Minimum bulk size', maximum_bulk_size: 'Maximum bulk size (optional)', promo_paid_slots: 'Promotion threshold', promo_free_slots: 'Free slots per threshold', roster_max_rows: 'Maximum roster rows',
    roster_max_bytes: 'Roster file limit (bytes)', receipt_max_bytes: 'Receipt limit (bytes)', supporting_document_max_bytes: 'Supporting document limit (bytes)', image_max_bytes: 'Image limit (bytes)',
    individual_opens_at: 'Individual registration opens', individual_closes_at: 'Individual registration closes', bulk_opens_at: 'Bulk registration opens', bulk_closes_at: 'Bulk registration closes', competition_opens_at: 'Competition registration opens', competition_closes_at: 'Competition registration closes', early_bird_starts_at: 'Early bird starts', early_bird_ends_at: 'Early bird ends',
    substitution_closes_at: 'Substitution cutoff', evaluation_opens_at: 'Evaluation opens', evaluation_closes_at: 'Evaluation closes',
    registration_terms: 'Registration terms', no_refund_policy: 'No-refund policy', substitution_policy: 'Substitution policy',
} as const;
type TextKey = keyof typeof textFields;
type Values = Record<SwitchKey, boolean> & Record<TextKey, string> & { promo_basis: 'paying_slots' | 'total_slots'; participant_fields:Question[] };
type Props = { edition: { id: number; title: string; status: string; capacity: number | null; congress_date: string | null; legacy_attendance_window: {enabled: boolean; opens_at: string | null; closes_at: string | null} | null }; revision: string; draftVersion: number | null; publishedVersion: number | null; selectedVersion: number | null; values: Values; versions: {version: number; status: string; published_at: string | null}[] };
const input = 'w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 disabled:bg-slate-100 disabled:opacity-80';
const primary = 'rounded-md bg-primary px-4 py-2 text-sm font-medium text-white disabled:opacity-50';
const panel = 'space-y-4 rounded-xl border border-slate-200 bg-white p-5';
const operational: SwitchKey[] = ['public_individual_enabled','public_bulk_enabled','public_competition_enabled','internal_participant_enabled','internal_competition_enabled','walk_in_enabled','evaluation_enabled','certificate_generation_enabled','certificate_delivery_enabled','approval_email_enabled'];

function SettingsForm({ edition, revision, values, draftVersion, selectedVersion }: Props) {
    const locked = edition.status === 'archived';
    const form = useForm({...values, revision});
    function save(e: FormEvent) {
        e.preventDefault();
        form.put(`${base}/${edition.id}/settings`, {preserveScroll: true});
    }
    function toggle(key: SwitchKey) {
        return <label key={key} className="flex items-center justify-between gap-3 rounded-lg border border-slate-200 p-3 text-sm"><span>{switches[key]}</span><input type="checkbox" className="size-4 accent-primary" disabled={locked} checked={form.data[key]} onChange={e => form.setData(key, e.target.checked)}/></label>;
    }
    function field(key: TextKey, type = 'text') {
        return <label key={key} className="block text-sm"><span className="mb-1 block font-medium">{textFields[key]}</span>{type === 'textarea' ? <textarea className={input} disabled={locked} rows={4} value={form.data[key]} onChange={e => form.setData(key,e.target.value)}/> : <input className={input} disabled={locked} type={type} step={type === 'number' ? '1' : undefined} min={type === 'number' ? '0' : undefined} value={form.data[key]} onChange={e => form.setData(key,e.target.value)}/>} {form.errors[key] && <span className="block text-red-700">{form.errors[key]}</span>}</label>;
    }
    return <form onSubmit={save} className="space-y-4">
        <section className={panel}><h2 className="text-lg font-semibold">Registration availability</h2><p className="text-sm text-slate-600">Dates and times use Philippine time (Asia/Manila). Individual, bulk and competition registration can be enabled after their required settings are complete. Internal competition encoding requires documented authorization. Paid competitions require a configured payment method.</p><div className="grid gap-3 md:grid-cols-2">{operational.slice(0,6).map(toggle)}{toggle('allow_other_institutions')}</div><div className="grid gap-3 md:grid-cols-2">{(['individual_opens_at','individual_closes_at','bulk_opens_at','bulk_closes_at','competition_opens_at','competition_closes_at'] as TextKey[]).map(k => field(k,'datetime-local'))}</div></section>
        <section className={panel}><h2 className="text-lg font-semibold">Fees and bulk registration</h2><p className="text-sm text-slate-600">Enter actual approved fees only. Blank means unconfigured, while 0 means free. Promotion threshold uses the selected basis.</p><div className="grid gap-3 md:grid-cols-2">{field('regular_fee')}{field('early_bird_fee')}{toggle('early_bird_enabled')}{toggle('bulk_promo_enabled')}{field('early_bird_starts_at','datetime-local')}{field('early_bird_ends_at','datetime-local')}{field('minimum_bulk_size','number')}{field('maximum_bulk_size','number')}{field('promo_paid_slots','number')}{field('promo_free_slots','number')}<label className="text-sm">Promotion basis<select className={input} disabled={locked} value={form.data.promo_basis} onChange={e => form.setData('promo_basis',e.target.value as Values['promo_basis'])}><option value="paying_slots">Paying attendees (threshold excludes free slots)</option><option value="total_slots">Total attendees (threshold includes free slots)</option></select></label>{toggle('early_bird_bulk_promo_stackable')}</div></section>
        <section className={panel}><h2 className="text-lg font-semibold">Registration questions</h2><QuestionEditor questions={form.data.participant_fields} change={q=>form.setData('participant_fields',q)} disabled={locked}/></section>
        <section className={panel}><h2 className="text-lg font-semibold">Participant policies</h2><div className="grid gap-3 md:grid-cols-2">{(['individual_substitution_enabled','bulk_substitution_enabled','payment_resubmission_enabled'] as SwitchKey[]).map(toggle)}{field('substitution_closes_at','datetime-local')}</div>{field('registration_terms','textarea')}{field('no_refund_policy','textarea')}{field('substitution_policy','textarea')}<p className="text-sm text-muted-foreground">Formatting: # headings, **bold**, - bullet lists. Raw HTML is displayed as text.</p><details className="rounded-lg border p-3"><summary className="font-semibold">Policy preview</summary>{(['registration_terms','no_refund_policy','substitution_policy'] as const).map(key=><div key={key} className="mt-3 border-t pt-3"><h3 className="font-semibold">{textFields[key]}</h3><PolicyDocument content={form.data[key]}/></div>)}</details></section>
        <section className={panel}><h2 className="text-lg font-semibold">Operational availability</h2><p className="text-sm text-slate-600">Attendance is automatically available for the entire official congress date (Philippine time). No attendance schedule is needed. Evaluation availability is configured separately.</p><p className="text-sm font-medium">Congress date: {edition.congress_date ?? 'Not configured'}</p>{edition.status === 'archived' && edition.legacy_attendance_window && <p className="text-sm text-slate-600">Historical attendance settings (read-only): {edition.legacy_attendance_window.enabled ? 'enabled' : 'disabled'}; {edition.legacy_attendance_window.opens_at ?? 'not recorded'} to {edition.legacy_attendance_window.closes_at ?? 'not recorded'}.</p>}<div className="grid gap-3 md:grid-cols-2">{operational.slice(6).map(toggle)}{(['evaluation_opens_at','evaluation_closes_at'] as TextKey[]).map(k => field(k,'datetime-local'))}</div></section>
        <section className={panel}><h2 className="text-lg font-semibold">Upload limits</h2><p className="text-sm text-slate-600">Limits are stored in bytes. Future upload handlers must also enforce PHP and hosting limits.</p><div className="grid gap-3 md:grid-cols-2">{(['roster_max_rows','roster_max_bytes','receipt_max_bytes','supporting_document_max_bytes','image_max_bytes'] as TextKey[]).map(k => field(k,'number'))}</div></section>
        {!locked && <section className={panel}><h2 className="text-lg font-semibold">Save configuration draft</h2><p className="text-sm text-slate-600">{draftVersion ? 'Update saved draft.' : selectedVersion ? 'Start a new draft. Published settings remain unchanged.' : 'Create the first settings draft.'} Saving does not send emails or open registration.</p>{Object.entries(form.errors).map(([key,error]) => <p key={key} role="alert" className="text-sm text-red-700">{key}: {error}</p>)}<button className={primary} disabled={form.processing || !form.isDirty}>Save settings draft</button></section>}
    </form>;
}

function PublishForm({ edition, revision, values, draftVersion }: Props) {
    const form = useForm({revision, confirmed: false});
    const unavailable: SwitchKey[] = ['individual_substitution_enabled','payment_resubmission_enabled','allow_other_institutions'];
    const open = unavailable.some(key => values[key]);
    if (edition.status === 'archived' || !draftVersion) return null;
    return <form className={panel} onSubmit={e => {e.preventDefault(); form.post(`${base}/${edition.id}/settings/publish`, {preserveScroll:true});}}>
        <h2 className="text-lg font-semibold">Publish settings</h2><p className="text-sm text-slate-600">Only saved settings will be published. Unsaved changes are not included.</p>{open && <p className="text-sm text-amber-800">Turn off and save unavailable features before publishing.</p>}
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.data.confirmed} onChange={e => form.setData('confirmed',e.target.checked)}/> Confirm publication of these saved settings.</label>{Object.entries(form.errors).map(([key,error]) => <p key={key} role="alert" className="text-sm text-red-700">{error}</p>)}<button className={primary} disabled={open || form.processing || !form.data.confirmed}>Publish settings</button>
    </form>;
}

export default function EditionSettings(props: Props) {
    const {edition, revision, draftVersion, publishedVersion, selectedVersion} = props;
    return <><Head title="Edition Settings"/><main className="min-h-full space-y-5 bg-background p-4 text-brand-deep md:p-7"><Link href={base} className="text-sm underline">Back to Congress Editions</Link><header><p className="text-xs font-semibold uppercase tracking-widest text-primary">Edition configuration</p><h1 className="text-2xl font-bold">{edition.title}</h1><p className="text-sm text-slate-600">Status: {edition.status} · Capacity: {edition.capacity ?? 'Not configured'}</p></header><section className={panel}><p className="text-sm text-slate-600">Settings status</p><p className="font-semibold">{draftVersion ? (publishedVersion?'Unpublished changes':'Draft') : publishedVersion?'Published':'Not configured'}</p></section>
    {edition.status === 'archived' && <section className={panel}><h2 className="font-semibold">Historical edition · read only</h2><p className="text-sm text-slate-600">{selectedVersion === null ? 'No historical settings have been recorded. No defaults or fees have been assigned to this edition.' : 'Viewing saved historical settings. These cannot be edited.'}</p></section>}
    {(edition.status !== 'archived' || selectedVersion !== null) && <SettingsForm key={`edit-${revision}`} {...props}/>}
    <section className={panel}><h2 className="font-semibold">Payment methods</h2><p className="text-sm text-slate-600">Manage receiving accounts and payment QR images for the saved settings version.</p><Link href={`${base}/${edition.id}/payment-methods`} className="inline-block rounded-md border border-slate-300 px-4 py-2 text-sm font-medium">View payment methods</Link></section><section className={panel}><h2 className="font-semibold">Institutions and schedule</h2><p className="text-sm text-slate-600">Manage eligible institutions and the congress program for the saved settings version.</p><Link href={`${base}/${edition.id}/program`} className="inline-block rounded-md border border-slate-300 px-4 py-2 text-sm font-medium">View institutions and schedule</Link></section><PublishForm key={`publish-${revision}`} {...props}/></main></>;
}
EditionSettings.layout = {breadcrumbs: [{title:'Congress Editions',href:base},{title:'Settings'}]};
