import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';

type Colors = Record<string, string>;
type Branding = { version: number; status: string; colors: Colors };
type Template = { id: number; version: number; status: string; subject_template: string; body_template: string };
type Scope = { edition_id: number | null; colors: Colors; branding: Branding[]; templates: Record<string, Template[]> };
type Props = { scopes: Record<string, Scope>; defaults: Colors; subjects: Record<string, string> };
const labels: Record<string, string> = { primary_color: 'Heading and footer', secondary_color: 'Primary accent (action color adjusted for contrast)', accent_color: 'Highlight', muted_accent_color: 'Soft highlight', background_color: 'Page background', surface_color: 'Card background', text_color: 'Body text' };
const control = 'mt-1 w-full rounded-lg border bg-card p-2 text-sm';

function Editor({ scope, data, kind, defaults, subjects }: { scope: string; data: Scope; kind: string; defaults: Colors; subjects: Props['subjects'] }) {
    const branding = kind === 'branding';
    const history = data.templates[kind] ?? [];
    const current = history.find(t => t.status === 'published');
    const form = useForm({ kind, scope, edition_id: data.edition_id, base_version: branding ? data.branding[0]?.version ?? 0 : history[0]?.version ?? 0, colors: { ...data.colors }, subject: current?.subject_template ?? subjects[kind] ?? '', body: current?.body_template ?? '', password: '', reason: '', confirmed: false });
    const c = form.data.colors;
    const button = { backgroundColor: c.primary_color, color: '#FFFFFF' };
    return <form className="space-y-5" onSubmit={e => { e.preventDefault(); form.post('/admin/system-customization', { preserveScroll: true, onFinish: () => form.reset('password') }); }}>
        {branding ? <>
            <p className="text-sm text-muted-foreground">Publish a light-mode palette. Global settings are used when no active-edition override is published. The logo and fonts remain fixed. Buttons use a contrast-adjusted version of the secondary color.</p>
            <div className="grid gap-3 sm:grid-cols-2">{Object.entries(labels).map(([key, label]) => <label key={key} className="text-sm font-medium">{label}<span className="mt-1 flex items-center gap-2"><input aria-label={label} type="color" value={c[key]} onChange={e => form.setData('colors', { ...c, [key]: e.target.value })} className="h-10 w-14 cursor-pointer rounded border"/><code>{c[key]}</code></span></label>)}</div>
            <button type="button" className="rounded-lg border px-3 py-2 text-sm" onClick={() => form.setData('colors', { ...defaults })}>Restore default palette in editor</button>
            <section className="space-y-3 rounded-xl border p-4" style={{ backgroundColor: c.background_color, color: c.text_color }}><h2 className="text-lg font-heading font-bold" style={{ color: c.primary_color }}>Live palette preview</h2><div className="grid gap-3 sm:grid-cols-2">{['Public registration', 'Personnel login', 'Dashboard', 'Attendance scanner'].map(title => <div key={title} className="rounded-lg border p-3" style={{ backgroundColor: c.surface_color }}><p className="font-semibold" style={{ color: c.primary_color }}>{title}</p><p className="my-2 text-sm">Sample heading, body text and action.</p><span className="inline-block rounded px-3 py-2 text-sm font-semibold" style={button}>Continue</span></div>)}</div><div className="rounded p-3" style={{ backgroundColor: c.muted_accent_color }}>Example highlighted notice</div></section>
            <details className="rounded-lg border p-3"><summary className="font-semibold">Palette version history ({data.branding.length})</summary>{data.branding.map(v => <div key={v.version} className="mt-2 flex flex-wrap items-center gap-2 text-sm">Version {v.version} · {v.status}{Object.values(v.colors).map((color, i) => <span key={i} title={color} className="size-5 rounded border" style={{ backgroundColor: color }}/>)}</div>)}</details>
        </> : <>
            <p className="text-sm text-muted-foreground">The mandatory approval or certificate message and its private attachment remain unchanged. Customize the subject and additional plain-text instructions only. Already queued messages retain their original template version.</p>
            <label className="block font-medium text-sm">Subject<input required maxLength={150} className={control} value={form.data.subject} onChange={e=>form.setData('subject',e.target.value)}/></label>
            <label className="block font-medium text-sm">Additional instructions<textarea required maxLength={5000} rows={6} className={control} value={form.data.body} onChange={e=>form.setData('body',e.target.value)}/></label>
            <section className="rounded-xl border bg-card p-4 text-sm"><h2 className="mb-2 font-heading text-base font-bold">Email preview</h2><p className="font-semibold">{form.data.subject}</p><p className="my-3 text-muted-foreground">{kind === 'registration_approved' ? 'Your registration for [Congress title] has been approved. Reference: [reference]. Present the attached private QR code. Do not post it publicly.' : 'Your certificate for [Congress title] is attached. Reference: [reference]. Verify its authenticity on the official system.'}</p><p className="whitespace-pre-wrap break-words">{form.data.body}</p></section>
            <details className="rounded-lg border p-3"><summary className="font-semibold">Email version history ({history.length})</summary>{history.map(v => <div key={v.id} className="mt-3 border-t pt-2 text-sm"><p className="font-semibold">Version {v.version} · {v.status}</p><p>{v.subject_template}</p><p className="whitespace-pre-wrap break-words">{v.body_template}</p></div>)}</details>
        </>}
        <label className="block font-medium text-sm">Publication reason<input required maxLength={1000} className={control} value={form.data.reason} onChange={e=>form.setData('reason',e.target.value)}/></label>
        <label className="block font-medium text-sm">Current password<input type="password" required autoComplete="current-password" className={control} value={form.data.password} onChange={e=>form.setData('password',e.target.value)}/></label>
        <label className="flex items-start gap-2 text-sm"><input type="checkbox" required checked={form.data.confirmed} onChange={e=>form.setData('confirmed',e.target.checked)}/> I confirm these settings are approved for publication.</label>
        {Object.entries(form.errors).map(([key,error])=><p key={key} role="alert" className="text-sm text-destructive">{error}</p>)}
        <button disabled={form.processing || !form.data.confirmed} className="rounded-lg bg-primary px-4 py-2 font-semibold text-primary-foreground disabled:opacity-50">Publish {branding?'palette':'email template'}</button>
    </form>;
}
export default function SystemCustomization({ scopes, defaults, subjects }: Props) {
    const [scope,setScope]=useState('global'); const [kind,setKind]=useState('branding'); const data=scopes[scope]??scopes.global;
    return <><Head title="System Appearance & Email"/><main className="mx-auto max-w-4xl space-y-5 p-4 sm:p-6"><h1 className="font-heading text-3xl font-bold">System Appearance & Email</h1><p className="text-muted-foreground">Versioned settings for the global system and the current congress.</p><label className="block text-sm font-medium">Configuration scope<select className={control} value={scope} onChange={e=>setScope(e.target.value)}><option value="global">Global defaults</option>{scopes.edition&&<option value="edition">Current congress override</option>}</select></label><div className="flex flex-wrap gap-2">{[['branding','Appearance'],['registration_approved','Registration approval email'],['certificate_issued','Certificate email']].map(([key,label])=><button key={key} type="button" aria-pressed={kind===key} className={`rounded-lg border px-3 py-2 text-sm font-semibold ${kind===key?'bg-primary text-primary-foreground':''}`} onClick={()=>setKind(key)}>{label}</button>)}</div><section className="rounded-xl border bg-card p-4 sm:p-6"><Editor key={`${scope}-${kind}-${data.branding[0]?.version??0}-${data.templates[kind]?.[0]?.version??0}`} scope={scope} kind={kind} data={data} defaults={defaults} subjects={subjects}/></section></main></>;
}
