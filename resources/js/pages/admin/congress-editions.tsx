import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';

type Fields = { edition_number: string; congress_date: string; theme: string; description: string; host_institution: string; venue: string; venue_address: string; capacity: string };
type Edition = { id: number; status: 'draft' | 'published' | 'archived'; is_current: boolean; revision: string; title: string; slug: string; is_qa: boolean; year: number; congress_date: string | null; legacy_date_range: {start_date: string | null; end_date: string | null} | null } & { [K in Exclude<keyof Fields, 'congress_date'>]: string | number | null };
const base = '/admin/congress-editions';
const empty: Fields = { edition_number: '', congress_date: '', theme: '', description: '', host_institution: '', venue: '', venue_address: '', capacity: '' };
const fields: { key: keyof Fields; label: string; type?: string; required?: boolean; long?: boolean; placeholder?: string }[] = [
    { key: 'edition_number', label: 'Edition number', type: 'number', required: true }, { key: 'congress_date', label: 'Congress date', type: 'date', required: true },
    { key: 'theme', label: 'Theme', long: true, placeholder: 'e.g. Empowering Sustainable Innovation Through Information Technology' }, { key: 'host_institution', label: 'Host institution', required: true, placeholder: 'e.g. Divine Word College of Calapan, Inc.' }, { key: 'venue', label: 'Venue', placeholder: 'e.g. College Gymnasium' },
    { key: 'venue_address', label: 'Venue address', long: true, placeholder: 'e.g. Calapan City, Oriental Mindoro' }, { key: 'description', label: 'Description', long: true, placeholder: 'e.g. A regional gathering of IT students and professionals' },
    { key: 'capacity', label: 'Capacity', type: 'number', placeholder: 'e.g. 500' },
];
const input = 'w-full rounded-md border border-input bg-card px-3 py-2 text-sm text-foreground';
const primary = 'rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground disabled:opacity-50';
const secondary = 'rounded-md border border-input bg-card px-3 py-2 text-sm font-medium text-slate-800 disabled:opacity-50';

function editionTitle(value: string) {
    const n = Number(value);
    if (!Number.isInteger(n) || n < 1 || n > 32767) return 'Enter an official edition number';
    const suffix = n % 100 >= 11 && n % 100 <= 13 ? 'th' : ({ 1: 'st', 2: 'nd', 3: 'rd' } as Record<number, string>)[n % 10] ?? 'th';
    return `${n}${suffix} MIMAROPA Regional IT Congress`;
}

function Editor({ edition, qaCreationNumber, nextEditionNumber, close }: { edition?: Edition; qaCreationNumber: number | null; nextEditionNumber: number; close: () => void }) {
    const initial = { ...empty, edition_number: String(nextEditionNumber) };
    if (edition) for (const key of Object.keys(empty) as (keyof Fields)[]) initial[key] = String(edition[key] ?? '');
    const form = useForm({ ...initial, revision: edition?.revision ?? '' });
    function save(e: FormEvent) {
        e.preventDefault();
        const options = { onSuccess: close, preserveScroll: true };
        if (edition) form.patch(`${base}/${edition.id}`, options);
        else form.post(base, options);
    }
    return <form onSubmit={save} className="rounded-xl border border-border bg-card p-5 shadow-sm">
        <h2 className="mb-4 text-lg font-semibold">{edition ? 'Edit draft edition' : 'Create congress edition'}</h2>
        <p className="mb-4 text-sm text-muted-foreground">Use confirmed organizer information only. Unconfirmed optional fields may be left blank in drafts.</p>
        {(!edition && qaCreationNumber !== null) && <p className="mb-4 rounded-md bg-amber-50 p-3 text-sm text-amber-900">Hosted QA is configured for edition {qaCreationNumber}. Use authorized test records only.</p>}
        <p className="mb-4 rounded-md bg-muted p-3 text-sm"><strong>Congress title</strong><br/>{editionTitle(form.data.edition_number)}<br/><span className="text-muted-foreground">Automatically generated</span></p>
        <p className="mb-3 text-sm text-muted-foreground">Congress year: {form.data.congress_date.slice(0,4) || 'Select a date'}. Schedule pre-congress activities separately in the program.</p>
        {edition && !edition.congress_date && edition.legacy_date_range && <p className="mb-3 text-sm text-amber-800">Recorded dates differ. Select the confirmed official congress date before saving.</p>}
        <div className="grid gap-4 md:grid-cols-2">{fields.map(({key,label,type,required,long,placeholder}) => <label key={key} className={`block text-sm font-medium ${long ? 'md:col-span-2' : ''}`}>
            <span className="mb-1 block">{label}{required ? ' *' : ''}</span>
            {long ? <textarea className={input} placeholder={placeholder} value={form.data[key]} onChange={e => form.setData(key,e.target.value)} rows={3}/> : <input className={input} type={type ?? 'text'} required={required} placeholder={placeholder} maxLength={key === 'host_institution' ? 255 : undefined} value={form.data[key]} onChange={e => form.setData(key,e.target.value)}/>}
            {form.errors[key] && <span className="mt-1 block text-sm text-red-700">{form.errors[key]}</span>}
        </label>)}</div>
        {form.errors.revision && <p role="alert" className="mt-3 text-sm text-red-700">{form.errors.revision}</p>}
        <div className="mt-5 flex gap-2"><button className={primary} disabled={form.processing}>Save draft</button><button type="button" className={secondary} onClick={close}>Cancel</button></div>
    </form>;
}

function Transition({ edition, action, close }: { edition: Edition; action: 'publish' | 'archive'; close: () => void }) {
    const form = useForm({ revision: edition.revision, confirmed: true, reason: '' });
    return <form className="mt-4 rounded-lg border border-border bg-card p-4" onSubmit={e => { e.preventDefault(); form.post(`${base}/${edition.id}/${action}`, { preserveScroll: true, onSuccess: close }); }}>
        <h3 className="font-semibold">{action === 'publish' ? 'Publish as current edition' : edition.is_qa ? 'Retire QA congress' : 'Archive concluded edition'}</h3>
        <p className="my-2 text-sm text-muted-foreground">{action === 'publish' ? 'This does not open registration or send emails. Confirm all event details first.' : edition.is_qa ? 'Retirement removes this test congress from the public homepage and current workspace. Disable hosted mail and both delivery flags first. All records remain archived.' : 'This removes current status and preserves historical records.'}</p>
        {action==='archive'&&edition.is_qa&&<label className="block text-sm font-medium">Reason for QA retirement<textarea className={input} required minLength={10} maxLength={500} placeholder="e.g. Controlled testing completed; retiring QA edition before the official congress." value={form.data.reason} onChange={e=>form.setData('reason',e.target.value)} rows={3}/></label>}{Object.values(form.errors).map((error,i) => <p key={i} role="alert" className="text-sm text-red-700">{error}</p>)}
        <div className="mt-3 flex gap-2"><button className={primary} disabled={form.processing}>Confirm {action}</button><button type="button" className={secondary} onClick={close}>Cancel</button></div>
    </form>;
}

export default function CongressEditions({ editions, nextEditionNumber, qaCreationNumber }: { editions: Edition[]; qaCreationNumber: number | null; nextEditionNumber: number }) {
    const [editor,setEditor] = useState<number | 'new' | null>(null);
    const [transition,setTransition] = useState<{id:number; action:'publish'|'archive'} | null>(null);
    const [query,setQuery] = useState('');
    const [status,setStatus] = useState('all');
    const [scope,setScope]=useState('official');
    const selected = editions.find(e => e.id === editor);
    const filtered = editions.filter(e => (scope==='all'||(scope==='qa'?e.is_qa:!e.is_qa)) && (status === 'all' || e.status === status) && `${e.title} ${e.year} ${e.edition_number} ${e.theme ?? ''}`.toLowerCase().includes(query.toLowerCase()));
    return <>
        <Head title="Congress Editions"/>
        <main className="min-h-full space-y-5 bg-background p-4 text-brand-deep md:p-7">
            <div className="flex flex-wrap items-start justify-between gap-3"><div><p className="text-xs font-semibold uppercase tracking-widest text-primary">Administration</p><h1 className="text-2xl font-bold">Congress Editions</h1><p className="mt-1 text-sm text-muted-foreground">Manage congress information and preserve historical editions.</p></div><div className="flex flex-wrap gap-2"><button className={primary} onClick={() => {setEditor('new'); setTransition(null);}}>Create edition</button></div></div>
            <div className="grid gap-3 sm:grid-cols-3">{[['Official editions',editions.filter(e => !e.is_qa).length],['Current edition',editions.find(e => e.is_current)?.title ?? 'None'],['Archived official editions',editions.filter(e => !e.is_qa && e.status === 'archived').length]].map(([label,value]) => <div key={label} className="rounded-xl border border-border bg-card p-4"><p className="text-sm text-muted-foreground">{label}</p><p className="mt-1 text-2xl font-bold">{value}</p></div>)}</div>
            {editor !== null && <Editor key={editor} edition={selected} qaCreationNumber={qaCreationNumber} nextEditionNumber={nextEditionNumber} close={() => setEditor(null)}/>}
            <div className="flex flex-wrap gap-3"><label className="flex-1 text-sm">Search editions<input className={input} placeholder="e.g. congress year or theme" value={query} onChange={e => setQuery(e.target.value)}/></label><label className="text-sm">Edition type<select className={input} value={scope} onChange={e=>setScope(e.target.value)}><option value="official">Official editions</option><option value="qa">QA editions</option><option value="all">All editions</option></select></label><label className="text-sm">Status<select className={input} value={status} onChange={e => setStatus(e.target.value)}><option value="all">All statuses</option><option value="draft">Draft</option><option value="published">Published</option><option value="archived">Archived</option></select></label></div>
            {filtered.length === 0 && <p className="rounded-xl border border-border bg-card p-6 text-sm text-muted-foreground">No matching congress editions.</p>}
            {filtered.map(e => <article key={e.id} className="rounded-xl border border-border bg-card p-5"><div className="flex flex-wrap items-start justify-between gap-3"><div><p className="text-xs font-medium text-muted-foreground">Edition {e.edition_number} · {e.year}{e.is_qa ? ' · Authorized QA' : ''}</p><h2 className="text-lg font-semibold">{e.title}</h2><p className="mt-1 text-sm text-muted-foreground">{e.theme || 'Theme not configured'}</p></div><span className="rounded-full bg-muted px-3 py-1 text-xs font-semibold capitalize">{e.status}{e.is_current ? ' · Current' : ''}</span></div>
                <dl className="my-4 grid gap-3 text-sm sm:grid-cols-3"><div><dt className="text-muted-foreground">{!e.congress_date && e.legacy_date_range ? 'Recorded dates (legacy)' : 'Congress date'}</dt><dd>{e.congress_date || (e.legacy_date_range ? `${e.legacy_date_range.start_date ?? 'Unknown'} to ${e.legacy_date_range.end_date ?? 'Unknown'} (official date unconfirmed)` : 'Not configured')}</dd></div><div><dt className="text-muted-foreground">Venue</dt><dd>{e.venue || 'Not configured'}</dd></div><div><dt className="text-muted-foreground">Capacity</dt><dd>{e.capacity ?? 'Not configured'}</dd></div></dl>
                <details className="mb-3 text-sm"><summary className="cursor-pointer">View edition details</summary><div className="mt-2 space-y-1 text-slate-700"><p>Host: {e.host_institution || 'Not configured'}</p>{e.is_qa && <p className="break-all">Testing setup identifier: {e.slug}</p>}<p>Address: {e.venue_address || 'Not configured'}</p><p className="whitespace-pre-wrap">{e.description}</p></div></details>
                <div className="flex flex-wrap gap-2"><Link href={`${base}/${e.id}/settings`} className={secondary}>{e.status === 'archived' ? 'View settings' : 'Edition settings'}</Link>{e.status === 'draft' && <><button className={secondary} onClick={() => {setEditor(e.id);setTransition(null);window.scrollTo({top:0,behavior:'smooth'});}}>Edit draft</button><button className={secondary} onClick={() => {setEditor(null);setTransition({id:e.id,action:'publish'});}}>Publish</button></>}{e.status === 'published' && <button className={secondary} onClick={() => {setEditor(null);setTransition({id:e.id,action:'archive'});}}>{e.is_qa ? 'Retire QA congress' : 'Archive'}</button>}{e.status === 'archived' && <p className="text-sm text-muted-foreground">Historical edition · read only</p>}</div>
                {transition?.id === e.id && <Transition key={`${e.id}-${transition.action}`} edition={e} action={transition.action} close={() => setTransition(null)}/>}
            </article>)}
        </main>
    </>;
}
CongressEditions.layout = { breadcrumbs: [{ title: 'Congress Editions', href: base }] };
