import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';

type Fields = { edition_number: string; year: string; title: string; slug: string; theme: string; tagline: string; description: string; host_institution: string; venue: string; venue_address: string; start_date: string; end_date: string; capacity: string };
type Edition = { id: number; status: 'draft' | 'published' | 'archived'; is_current: boolean; revision: string } & { [K in keyof Fields]: string | number | null };
const base = '/admin/congress-editions';
const empty: Fields = { edition_number: '', year: '', title: '', slug: '', theme: '', tagline: '', description: '', host_institution: '', venue: '', venue_address: '', start_date: '', end_date: '', capacity: '' };
const fields: { key: keyof Fields; label: string; type?: string; required?: boolean; long?: boolean }[] = [
    { key: 'edition_number', label: 'Edition number', type: 'number', required: true }, { key: 'year', label: 'Year', type: 'number', required: true },
    { key: 'title', label: 'Official title', required: true }, { key: 'slug', label: 'URL slug', required: true },
    { key: 'theme', label: 'Theme' }, { key: 'tagline', label: 'Tagline' }, { key: 'host_institution', label: 'Host institution' }, { key: 'venue', label: 'Venue' },
    { key: 'venue_address', label: 'Venue address', long: true }, { key: 'description', label: 'Description', long: true },
    { key: 'start_date', label: 'Start date', type: 'date' }, { key: 'end_date', label: 'End date', type: 'date' }, { key: 'capacity', label: 'Capacity', type: 'number' },
];
const input = 'w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900';
const primary = 'rounded-md bg-[#1C8C02] px-4 py-2 text-sm font-medium text-white disabled:opacity-50';
const secondary = 'rounded-md border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-800 disabled:opacity-50';

function Editor({ edition, close }: { edition?: Edition; close: () => void }) {
    const initial = { ...empty };
    if (edition) for (const key of Object.keys(empty) as (keyof Fields)[]) initial[key] = String(edition[key] ?? '');
    const form = useForm({ ...initial, revision: edition?.revision ?? '' });
    function save(e: FormEvent) {
        e.preventDefault();
        const options = { onSuccess: close, preserveScroll: true };
        if (edition) form.patch(`${base}/${edition.id}`, options);
        else form.post(base, options);
    }
    return <form onSubmit={save} className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
        <h2 className="mb-4 text-lg font-semibold">{edition ? 'Edit draft edition' : 'Create draft edition'}</h2>
        <p className="mb-4 text-sm text-slate-600">Use confirmed organizer information only. Unconfirmed optional fields may be left blank in drafts.</p>
        <div className="grid gap-4 md:grid-cols-2">{fields.map(({key,label,type,required,long}) => <label key={key} className={`block text-sm font-medium ${long ? 'md:col-span-2' : ''}`}>
            <span className="mb-1 block">{label}{required ? ' *' : ''}</span>
            {long ? <textarea className={input} value={form.data[key]} onChange={e => form.setData(key,e.target.value)} rows={3}/> : <input className={input} type={type ?? 'text'} required={required} value={form.data[key]} onChange={e => form.setData(key,e.target.value)}/>}
            {form.errors[key] && <span className="mt-1 block text-sm text-red-700">{form.errors[key]}</span>}
        </label>)}</div>
        {form.errors.revision && <p role="alert" className="mt-3 text-sm text-red-700">{form.errors.revision}</p>}
        <div className="mt-5 flex gap-2"><button className={primary} disabled={form.processing}>Save draft</button><button type="button" className={secondary} onClick={close}>Cancel</button></div>
    </form>;
}

function Transition({ edition, action, close }: { edition: Edition; action: 'publish' | 'archive'; close: () => void }) {
    const form = useForm({ revision: edition.revision, reason: '', confirmed: false, password: '' });
    return <form className="mt-4 rounded-lg border border-slate-200 bg-white p-4" onSubmit={e => { e.preventDefault(); form.post(`${base}/${edition.id}/${action}`, { preserveScroll: true, onSuccess: close, onFinish: () => form.reset('password') }); }}>
        <h3 className="font-semibold">{action === 'publish' ? 'Publish as current edition' : 'Archive concluded edition'}</h3>
        <p className="my-2 text-sm text-slate-600">{action === 'publish' ? 'This does not open registration or send emails. Confirm all event details first.' : 'This removes current status and preserves historical records.'} Confirm your current password to continue.</p>
        <label className="block text-sm">Reason<textarea className={input} rows={2} required value={form.data.reason} onChange={e => form.setData('reason', e.target.value)}/></label>
        <label className="mt-3 block text-sm">Current password<input className={input} type="password" autoComplete="current-password" required value={form.data.password} onChange={e => form.setData('password',e.target.value)}/></label>
        <label className="my-3 flex items-center gap-2 text-sm"><input type="checkbox" checked={form.data.confirmed} onChange={e => form.setData('confirmed',e.target.checked)}/> I am authorized to perform this action.</label>
        {Object.values(form.errors).map((error,i) => <p key={i} role="alert" className="text-sm text-red-700">{error}</p>)}
        <div className="mt-3 flex gap-2"><button className={primary} disabled={form.processing || !form.data.confirmed}>Confirm {action}</button><button type="button" className={secondary} onClick={close}>Cancel</button></div>
    </form>;
}

export default function CongressEditions({ editions }: { editions: Edition[] }) {
    const [editor,setEditor] = useState<number | 'new' | null>(null);
    const [transition,setTransition] = useState<{id:number; action:'publish'|'archive'} | null>(null);
    const [query,setQuery] = useState('');
    const [status,setStatus] = useState('all');
    const selected = editions.find(e => e.id === editor);
    const filtered = editions.filter(e => (status === 'all' || e.status === status) && `${e.title} ${e.year} ${e.edition_number} ${e.theme ?? ''}`.toLowerCase().includes(query.toLowerCase()));
    return <>
        <Head title="Congress Editions"/>
        <main className="min-h-full space-y-5 bg-[#F5F7F2] p-4 text-[#032902] md:p-7">
            <div className="flex flex-wrap items-start justify-between gap-3"><div><p className="text-xs font-semibold uppercase tracking-widest text-[#1C8C02]">Administration</p><h1 className="text-2xl font-bold">Congress Editions</h1><p className="mt-1 text-sm text-slate-600">Manage congress information and preserve historical editions.</p></div><button className={primary} onClick={() => {setEditor('new'); setTransition(null);}}>Create edition</button></div>
            <div className="grid gap-3 sm:grid-cols-3">{[['Total editions',editions.length],['Current edition',editions.find(e => e.is_current)?.edition_number ?? 'None'],['Archived editions',editions.filter(e => e.status === 'archived').length]].map(([label,value]) => <div key={label} className="rounded-xl border border-slate-200 bg-white p-4"><p className="text-sm text-slate-600">{label}</p><p className="mt-1 text-2xl font-bold">{value}</p></div>)}</div>
            {editor !== null && <Editor key={editor} edition={selected} close={() => setEditor(null)}/>}
            <div className="flex flex-wrap gap-3"><label className="flex-1 text-sm">Search editions<input className={input} value={query} onChange={e => setQuery(e.target.value)}/></label><label className="text-sm">Status<select className={input} value={status} onChange={e => setStatus(e.target.value)}><option value="all">All statuses</option><option value="draft">Draft</option><option value="published">Published</option><option value="archived">Archived</option></select></label></div>
            {filtered.length === 0 && <p className="rounded-xl border border-slate-200 bg-white p-6 text-sm text-slate-600">No matching congress editions.</p>}
            {filtered.map(e => <article key={e.id} className="rounded-xl border border-slate-200 bg-white p-5"><div className="flex flex-wrap items-start justify-between gap-3"><div><p className="text-xs font-medium text-slate-600">Edition {e.edition_number} · {e.year}</p><h2 className="text-lg font-semibold">{e.title}</h2><p className="mt-1 text-sm text-slate-600">{e.theme || 'Theme not configured'}</p></div><span className="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold capitalize">{e.status}{e.is_current ? ' · Current' : ''}</span></div>
                <dl className="my-4 grid gap-3 text-sm sm:grid-cols-3"><div><dt className="text-slate-600">Dates</dt><dd>{e.start_date || 'Not configured'}{e.end_date && e.end_date !== e.start_date ? ` to ${e.end_date}` : ''}</dd></div><div><dt className="text-slate-600">Venue</dt><dd>{e.venue || 'Not configured'}</dd></div><div><dt className="text-slate-600">Capacity</dt><dd>{e.capacity ?? 'Not configured'}</dd></div></dl>
                <details className="mb-3 text-sm"><summary className="cursor-pointer">View edition details</summary><div className="mt-2 space-y-1 text-slate-700"><p>Host: {e.host_institution || 'Not configured'}</p><p>Slug: {e.slug}</p><p>Tagline: {e.tagline || 'Not configured'}</p><p>Address: {e.venue_address || 'Not configured'}</p><p className="whitespace-pre-wrap">{e.description}</p></div></details>
                <div className="flex flex-wrap gap-2"><Link href={`${base}/${e.id}/settings`} className={secondary}>{e.status === 'archived' ? 'View settings' : 'Edition settings'}</Link>{e.status === 'draft' && <><button className={secondary} onClick={() => {setEditor(e.id);setTransition(null);window.scrollTo({top:0,behavior:'smooth'});}}>Edit draft</button><button className={secondary} onClick={() => {setEditor(null);setTransition({id:e.id,action:'publish'});}}>Publish</button></>}{e.status === 'published' && <button className={secondary} onClick={() => {setEditor(null);setTransition({id:e.id,action:'archive'});}}>Archive</button>}{e.status === 'archived' && <p className="text-sm text-slate-600">Historical edition · read only</p>}</div>
                {transition?.id === e.id && <Transition key={`${e.id}-${transition.action}`} edition={e} action={transition.action} close={() => setTransition(null)}/>}
            </article>)}
        </main>
    </>;
}
CongressEditions.layout = { breadcrumbs: [{ title: 'Congress Editions', href: base }] };
