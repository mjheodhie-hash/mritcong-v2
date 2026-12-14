import WorkspaceBack from '@/components/workspace-back';
import { ClipboardList, Award, Trophy, Palette, Wallet, School, Settings2, ArrowUpRight, type LucideIcon } from 'lucide-react';
import { Head, Link, useForm } from '@inertiajs/react';
import type { Question } from '@/components/registration-questions';
import TaskDialog from '@/components/task-dialog';
import { useState } from 'react';
import type { FormEvent } from 'react';

const base = '/admin/congress-editions';
const switches = {
    public_individual_enabled: 'Public individual registration', public_bulk_enabled: 'Public bulk registration', public_competition_enabled: 'Public competition registration',
    internal_participant_enabled: 'Staff-assisted participant registration', internal_competition_enabled: 'Staff-assisted competition registration', walk_in_enabled: 'Walk-in registration', allow_other_institutions: 'Allow other institutions',
    early_bird_enabled: 'Early-bird pricing', bulk_promo_enabled: 'Bulk discount', early_bird_bulk_promo_stackable: 'Combine early bird and bulk promotion',
    individual_substitution_enabled: 'Individual attendee replacements', bulk_substitution_enabled: 'Bulk attendee replacements', payment_resubmission_enabled: 'Payment resubmission',
    evaluation_enabled: 'Evaluation', certificate_generation_enabled: 'Certificate generation', certificate_delivery_enabled: 'Certificate delivery', approval_email_enabled: 'Registration and competition decision emails',
} as const;
type SwitchKey = keyof typeof switches;
const textFields = {
    regular_fee: 'Regular fee (₱)', early_bird_fee: 'Early-bird fee (₱)', minimum_bulk_size: 'Minimum bulk size', maximum_bulk_size: 'Maximum bulk size (optional)', promo_paid_slots: 'Group size threshold', promo_free_slots: 'Free slots per threshold', roster_max_rows: 'Maximum roster rows',
    roster_max_bytes: 'Roster file limit (bytes)', receipt_max_bytes: 'Receipt limit (bytes)', supporting_document_max_bytes: 'Supporting document limit (bytes)', image_max_bytes: 'Image limit (bytes)',
    individual_opens_at: 'Individual registration opens', individual_closes_at: 'Individual registration closes', bulk_opens_at: 'Bulk registration opens', bulk_closes_at: 'Bulk registration closes', competition_opens_at: 'Competition registration opens', competition_closes_at: 'Competition registration closes', early_bird_starts_at: 'Early bird starts', early_bird_ends_at: 'Early bird ends',
    substitution_closes_at: 'Replacement deadline', evaluation_opens_at: 'Evaluation opens', evaluation_closes_at: 'Evaluation closes',
    registration_terms: 'Registration terms', no_refund_policy: 'No-refund policy', substitution_policy: 'Replacement policy',
} as const;
type TextKey = keyof typeof textFields;
const examples: Partial<Record<TextKey,string>> = {regular_fee:'500.00',early_bird_fee:'450.00',minimum_bulk_size:'2',maximum_bulk_size:'100',promo_paid_slots:'30',promo_free_slots:'1',roster_max_rows:'500',roster_max_bytes:'2097152',receipt_max_bytes:'5242880',supporting_document_max_bytes:'5242880',image_max_bytes:'5242880',registration_terms:'e.g. Describe approved registration requirements.',no_refund_policy:'e.g. Describe approved cancellation and refund rules.',substitution_policy:'e.g. Explain eligibility, cutoff and authorization for replacements.'};
type Values = Record<SwitchKey, boolean> & Record<TextKey, string> & { promo_basis: 'paying_slots' | 'total_slots'; participant_fields:Question[] };
type Props = { readiness:{questionnaire:boolean;artwork:boolean;mail:boolean}; automaticRegistration: boolean; edition: { id: number; title: string; status: string; capacity: number | null; congress_date: string | null; legacy_attendance_window: {enabled: boolean; opens_at: string | null; closes_at: string | null} | null }; revision: string; draftVersion: number | null; publishedVersion: number | null; selectedVersion: number | null; values: Values; versions: {version: number; status: string; published_at: string | null}[] };
const input = 'w-full rounded-md border border-input bg-card px-3 py-2 text-sm text-foreground disabled:bg-muted disabled:opacity-80';
const primary = 'rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground disabled:opacity-50';
const panel = 'space-y-4 rounded-xl border border-border bg-card p-5';
function SettingTitle({icon:Icon,children}:{icon:LucideIcon;children:string}) {
    return <h2 className="mrit-setting-title"><span className="mrit-setting-icon"><Icon aria-hidden="true" className="size-5"/></span>{children}</h2>;
}
type Section = 'registration' | 'operations';

function SettingsForm({ edition, revision, values, section, close }: Props & {section: Section; close:()=>void}) {
    const locked = edition.status === 'archived';
    const form = useForm({...values,
        ...(!locked && !values.early_bird_enabled ? {early_bird_fee:'',early_bird_starts_at:'',early_bird_ends_at:''} : {}),
        ...(!locked && !values.bulk_promo_enabled ? {promo_paid_slots:'',promo_free_slots:''} : {}),
        revision, automatic_registration:true, automatic_pricing:true, compact_registration:true});
    function save(e: FormEvent) {
        e.preventDefault();
        form.put(`${base}/${edition.id}/settings`, {preserveScroll: true, onSuccess:close});
    }
    function field(key: TextKey, type = 'text') {
        return <label key={key} className="block text-sm"><span className="mb-1 block font-medium">{textFields[key]}</span>{type === 'textarea' ? <textarea className={input} disabled={locked} rows={4} placeholder={examples[key]} value={form.data[key]} onChange={e => form.setData(key,e.target.value)}/> : <input className={input} disabled={locked} type={type} placeholder={examples[key]} step={type === 'number' ? '1' : undefined} min={type === 'number' ? '0' : undefined} value={form.data[key]} onChange={e => form.setData(key,e.target.value)}/>} {form.errors[key] && <span className="block text-red-700">{form.errors[key]}</span>}</label>;
    }
    return <form onSubmit={save} className="space-y-5">
        {section==='registration'?<><section className="space-y-3"><h3 className="font-semibold">Registration deadlines</h3><p className="text-sm text-muted-foreground">Registration opens upon publication. Times are Philippine time.</p><div className="grid gap-3 sm:grid-cols-2">{field('individual_closes_at','datetime-local')}{field('bulk_closes_at','datetime-local')}</div></section>
        <section className="space-y-3 border-t pt-4"><h3 className="font-semibold">Fees and offers</h3><p className="text-sm text-muted-foreground">Leave unused offers blank. Group discounts count all attendees.</p>{Number(values.minimum_bulk_size)>2&&<p className="rounded-lg border p-3 text-sm">The previous settings used a larger minimum group size. Saving and publishing this draft uses the fixed two-person rule.</p>}{values.bulk_promo_enabled&&values.promo_basis==='paying_slots'&&<p role="alert" className="rounded-lg border p-3 text-sm">The previous group offer counts paying attendees only. Saving this draft uses the total attendee count. Review the offer before publishing.</p>}{values.early_bird_enabled&&values.bulk_promo_enabled&&!values.early_bird_bulk_promo_stackable&&<p role="alert" className="rounded-lg border p-3 text-sm">The previous offers do not combine. The new draft combines them.</p>}<div className="grid gap-3 sm:grid-cols-2">{field('regular_fee')}{field('early_bird_fee')}{field('early_bird_ends_at','datetime-local')}{field('promo_paid_slots','number')}{field('promo_free_slots','number')}</div></section>
        <section className="space-y-3 border-t pt-4"><h3 className="font-semibold">Attendee changes</h3><p className="text-sm text-muted-foreground">Authorized additions and replacements are allowed through congress day. No walk-ins.</p><p className="text-sm text-muted-foreground">Registration, refund and replacement rules use the published Public Privacy Notice. <Link href="/admin/registration-privacy" className="font-medium text-primary underline">View notice</Link></p>{(values.participant_fields?.length??0)>0&&<p className="text-sm">Previously configured registration questions are preserved in this draft. New questions belong in the evaluation editor.</p>}</section></>:<section className="space-y-3"><h3 className="font-semibold">Evaluation period</h3><p className="text-sm text-muted-foreground">Publish a questionnaire and certificate artwork before delivery.</p><div className="grid gap-3 sm:grid-cols-2">{(['evaluation_opens_at','evaluation_closes_at'] as TextKey[]).map(k=>field(k,'datetime-local'))}</div></section>}
        {Object.entries(form.errors).map(([key,error])=><p key={key} role="alert" className="text-sm text-red-700">{textFields[key as TextKey]??key}: {error}</p>)}
        <div className="flex flex-wrap justify-end gap-2 border-t pt-4"><button type="button" className="mrit-workspace-action" onClick={close}>Cancel</button><button className={primary} disabled={form.processing||locked}>Save settings draft</button></div>
    </form>;
}

function PublishForm({ edition, revision, draftVersion, close }: Props & {close:()=>void}) {
    const form = useForm({revision, confirmed: false});
    if (edition.status === 'archived' || !draftVersion) return null;
    return <form className={panel} onSubmit={e => {e.preventDefault(); form.post(`${base}/${edition.id}/settings/publish`, {preserveScroll:true,onSuccess:close});}}>
        <h2 className="text-lg font-semibold">Publish settings</h2><p className="text-sm text-muted-foreground">Only saved settings will be published. Unsaved changes are not included.</p>
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.data.confirmed} onChange={e => form.setData('confirmed',e.target.checked)}/> Confirm publication of these saved settings.</label>{Object.entries(form.errors).map(([key,error]) => <p key={key} role="alert" className="text-sm text-red-700">{error}</p>)}<button className={primary} disabled={form.processing || !form.data.confirmed}>Publish settings</button>
    </form>;
}

export default function EditionSettings(props: Props) {
    const {edition, revision, draftVersion, publishedVersion, selectedVersion, values, readiness} = props;
    const [section,setSection]=useState<Section|null>(null);
    const [publishing,setPublishing]=useState(false);
    const archived=edition.status==='archived';
    const status=draftVersion?(publishedVersion?'Unpublished changes':'Draft'):publishedVersion?'Published':'Not configured';
    const summary=(value:string)=>value?value.replace('T',' · '):'Not set';
    const fee=(value:string)=>value===''?'Not set':Number(value)===0?'Free':new Intl.NumberFormat('en-PH',{style:'currency',currency:'PHP'}).format(Number(value));
    const action='inline-flex items-center justify-center rounded-md border border-input px-3 py-2 text-sm font-medium hover:bg-accent focus-visible:ring-2 focus-visible:ring-primary';
    return <><Head title="Edition Settings"/><main className="min-h-full space-y-5 bg-background p-4 text-brand-deep md:p-7">
        <WorkspaceBack href={base}/>
        <header className="flex flex-wrap items-start justify-between gap-3"><div><p className="text-xs font-semibold uppercase tracking-widest text-primary">Congress Management</p><h1 className="flex items-center gap-2 text-2xl font-bold"><Settings2 aria-hidden="true" className="size-6 shrink-0 text-primary"/>{edition.title}</h1><p className="text-sm text-muted-foreground">{edition.congress_date??'Date not set'} · Capacity {edition.capacity??'Not set'} · {edition.status}</p></div><span className="rounded-full border bg-card px-3 py-1 text-sm font-medium">{status}</span></header>
        <div className="mrit-settings-grid grid gap-4 lg:grid-cols-2"><section className={panel}><div className="flex items-center justify-between gap-3"><SettingTitle icon={ClipboardList}>Registration</SettingTitle>{!archived&&<button className={action} onClick={()=>setSection('registration')}>{selectedVersion?'Edit':'Configure'}</button>}</div><dl className="grid gap-2 text-sm sm:grid-cols-2"><div><dt className="text-muted-foreground">Individual closes</dt><dd>{summary(values.individual_closes_at)}</dd></div><div><dt className="text-muted-foreground">Bulk closes</dt><dd>{summary(values.bulk_closes_at)}</dd></div><div><dt className="text-muted-foreground">Regular fee</dt><dd>{fee(values.regular_fee)}</dd></div><div><dt className="text-muted-foreground">Early bird</dt><dd>{values.early_bird_enabled?fee(values.early_bird_fee):'No offer'}</dd></div><div><dt className="text-muted-foreground">Group offer</dt><dd>{values.bulk_promo_enabled?`${values.promo_free_slots} free per ${values.promo_paid_slots} ${values.promo_basis==='paying_slots'?'paying attendees':'attendees'}`:'No offer'}</dd></div></dl></section>
        <section className={panel}><div className="flex items-center justify-between gap-3"><SettingTitle icon={Award}>Evaluation & certificates</SettingTitle>{!archived&&selectedVersion!==null&&<button className={action} onClick={()=>setSection('operations')}>Set dates</button>}</div><p className="text-sm text-muted-foreground">Evaluation: {summary(values.evaluation_opens_at)} to {summary(values.evaluation_closes_at)}</p><p className="text-sm">Certificates are generated for eligible attendees after evaluation when artwork and delivery are ready.</p>{!archived&&<div className="flex flex-wrap gap-2"><Link className={action} href={`${base}/${edition.id}/evaluation`}>Evaluation questions</Link><Link className={action} href={`${base}/${edition.id}/certificates`}>Certificate artwork</Link></div>}<p className="text-sm">Questionnaire: {readiness.questionnaire?'Published':'Needed'} · Artwork: {readiness.artwork?'Published':'Needed'} · Email: {readiness.mail?'Ready':'Not ready'}</p></section>
        {!archived&&<><section className={panel}><SettingTitle icon={Trophy}>Competition registration</SettingTitle><p className="text-sm text-muted-foreground">Set each competition’s mechanics, requirements and registration dates.</p><Link className={action} href={`${base}/${edition.id}/competitions`}>Configure competitions</Link></section><section className={panel}><SettingTitle icon={Palette}>Appearance &amp; Email</SettingTitle><p className="text-sm text-muted-foreground">Manage branding and email designs for this edition.</p><div className="flex flex-wrap items-center gap-3"><Link className={action} href={`${base}/${edition.id}/appearance`}>Configure appearance and email <ArrowUpRight className="ml-1 size-4" aria-hidden="true"/></Link><Link className={action} href={`/admin/system-customization?from_edition=${edition.id}`}>Appearance &amp; Email defaults <ArrowUpRight className="ml-1 size-4" aria-hidden="true"/></Link></div><p className="text-xs text-muted-foreground">Defaults apply when an edition has no saved design of its own.</p></section></>}<section className={panel}><SettingTitle icon={Wallet}>Payment methods</SettingTitle><p className="text-sm text-muted-foreground">Receiving accounts and payment QR images.</p><Link href={`${base}/${edition.id}/payment-methods`} className={action}>Manage payment methods</Link></section>
        <section className={panel}><SettingTitle icon={School}>Institutions</SettingTitle><p className="text-sm text-muted-foreground">Choose participating schools from the institution directory.</p><div className="flex flex-wrap gap-2"><Link href={`${base}/${edition.id}/program?section=institutions`} className={action}>Institutions</Link></div></section></div>
        {archived?<p className="rounded-lg border p-3 text-sm">Historical settings are read-only. {edition.legacy_attendance_window&&`Historical attendance window: ${edition.legacy_attendance_window.opens_at??'Not recorded'} to ${edition.legacy_attendance_window.closes_at??'Not recorded'}.`}</p>:<section className="flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-card p-4"><p className="text-sm text-muted-foreground">{draftVersion?'Review the saved draft before publication.':'Save registration configuration first.'}</p>{draftVersion&&<button className={primary} onClick={()=>setPublishing(true)}>Review and publish settings</button>}</section>}
        {section&&<TaskDialog title={section==='registration'?'Configure registration':'Configure evaluation and certificates'} description={edition.title} open onOpenChange={v=>{if(!v)setSection(null)}}><SettingsForm key={`${section}-${revision}`} {...props} section={section} close={()=>setSection(null)}/></TaskDialog>}
        {publishing&&<TaskDialog title="Review and publish settings" description={edition.title} open onOpenChange={v=>{if(!v)setPublishing(false)}}><PublishForm key={`publish-${revision}`} {...props} close={()=>setPublishing(false)}/></TaskDialog>}
    </main></>;
}
EditionSettings.layout = {breadcrumbs: [{title:'Congress Management',href:base},{title:'Settings'}]};
