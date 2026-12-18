import TaskDialog from '@/components/task-dialog';
import { Plus, CalendarDays, MapPin, Building2, AlignLeft, Pencil } from 'lucide-react';
import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';

type Fields = { edition_number: string; congress_date: string; theme: string; description: string; host_institution: string; venue: string; venue_address: string; capacity: string };
type Edition = { id: number; status: 'draft' | 'published' | 'archived'; is_current: boolean; revision: string; title: string; slug: string; is_qa: boolean; year: number; congress_date: string | null; legacy_date_range: {start_date: string | null; end_date: string | null} | null } & { [K in Exclude<keyof Fields, 'congress_date'>]: string | number | null };
const base = '/admin/congress-editions';
const empty: Fields = { edition_number: '', congress_date: '', theme: '', description: '', host_institution: '', venue: '', venue_address: '', capacity: '' };
const fields: { key: keyof Fields; label: string; type?: string; required?: boolean; long?: boolean; placeholder?: string }[] = [
    { key: 'edition_number', label: 'Edition number', type: 'number', required: true, placeholder: 'e.g. 9' }, { key: 'congress_date', label: 'Congress date', type: 'date', required: true },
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

function Editor({ edition, nextEditionNumber, close }: { edition?: Edition; nextEditionNumber: number; close: () => void }) {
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
        <p className="mb-4 rounded-md bg-muted p-3 text-sm"><strong>Congress title</strong><br/>{editionTitle(form.data.edition_number)}<br/><span className="text-muted-foreground">Automatically generated</span></p>
        <p className="mb-3 text-sm text-muted-foreground">Congress year: {form.data.congress_date.slice(0,4) || 'Select a date'}.</p>
        {edition && !edition.congress_date && edition.legacy_date_range && <p className="mb-3 text-sm text-amber-800">Recorded dates differ. Select the confirmed official congress date before saving.</p>}
        <div className="grid gap-4 md:grid-cols-2">{fields.map(({key,label,type,required,long,placeholder}) => <label key={key} className={`block text-sm font-medium ${long ? 'md:col-span-2' : ''}`}>
            <span className="mb-1 block">{label}{required ? ' *' : ''}</span>
            {long ? <textarea className={input} placeholder={placeholder} value={form.data[key]} onChange={e => form.setData(key,e.target.value)} rows={3}/> : <input className={input} type={type ?? 'text'} required={required} placeholder={placeholder} maxLength={key === 'host_institution' ? 255 : undefined} value={form.data[key]} onChange={e => form.setData(key,e.target.value)}/>}
            {form.errors[key] && <span role="alert" className="mt-1 block text-sm text-red-700">{form.errors[key]}</span>}
        </label>)}</div>
        {form.errors.revision && <p role="alert" className="mt-3 text-sm text-red-700">{form.errors.revision}</p>}
        <div className="mt-5 flex gap-2"><button className={primary} disabled={form.processing}>Save draft</button><button type="button" className={secondary} onClick={close}>Cancel</button></div>
    </form>;
}

function PublishedDetails({edition,close}:{edition:Edition;close:()=>void}) {
    const form=useForm({revision:edition.revision,congress_date:edition.congress_date??'',theme:String(edition.theme??''),venue:String(edition.venue??''),venue_address:String(edition.venue_address??''),description:String(edition.description??''),confirmed:false});
    const changed=form.data.congress_date!==edition.congress_date;
    return <form className="space-y-4" onSubmit={e=>{e.preventDefault();if(form.data.confirmed)form.patch(base+'/'+edition.id+'/details',{preserveScroll:true,onSuccess:close});}}>
        <div className="grid gap-4 sm:grid-cols-2">{(['congress_date','theme','venue','venue_address','description'] as const).map(key=><label key={key} className={'block text-sm font-medium '+(key==='description'||key==='theme'?'sm:col-span-2':'')}>{fields.find(f=>f.key===key)?.label}{['congress_date','theme','venue'].includes(key)&&<span className="text-destructive"> *</span>}
            {key==='description'||key==='theme'?<textarea rows={key==='description'?4:2} className={input} required={key==='theme'} maxLength={key==='theme'?255:10000} value={form.data[key]} onChange={e=>{form.setData(d=>({...d,[key]:e.target.value,confirmed:false}));}}/>:<input type={key==='congress_date'?'date':'text'} className={input} required={key!=='venue_address'} value={form.data[key]} onChange={e=>form.setData(d=>({...d,[key]:e.target.value,confirmed:false}))}/>}
            {form.errors[key]&&<span className="block text-sm text-destructive" role="alert">{form.errors[key]}</span>}</label>)}</div>
        {changed&&<p className="rounded-lg border bg-muted p-3 text-sm">Review registration, competition and evaluation dates separately. Existing confirmation emails are not changed or resent. Notify attendees of the new schedule. Existing attendance, evaluation and issued certificates stay unchanged. Review any printed certificates or notices that include the old date.</p>}
        <label className="flex items-start gap-2 text-sm"><input type="checkbox" checked={form.data.confirmed} onChange={e=>form.setData('confirmed',e.target.checked)}/> I confirm these congress details are correct.</label>
        {Object.entries(form.errors).filter(([key])=>!['congress_date','theme','venue','venue_address','description'].includes(key)).map(([key,error])=><p key={key} role="alert" className="text-sm text-destructive">{error}</p>)}
        <div className="flex flex-wrap gap-2"><button className={primary} disabled={form.processing||!form.data.confirmed}>Save changes</button><button type="button" className={secondary} onClick={close}>Cancel</button></div>
    </form>;
}

function Transition({ edition, action, close }: { edition: Edition; action: 'publish' | 'archive'; close: () => void }) {
    const form = useForm({ revision: edition.revision, confirmed: true, reason: '' });
    return <form className="mt-4 rounded-lg border border-border bg-card p-4" onSubmit={e => { e.preventDefault(); form.post(`${base}/${edition.id}/${action}`, { preserveScroll: true, onSuccess: close }); }}>
        <h3 className="font-semibold">{action === 'publish' ? 'Publish as current edition' : edition.is_qa ? 'Archive previous setup' : 'Archive concluded edition'}</h3>
        <p className="my-2 text-sm text-muted-foreground">{action === 'publish' ? 'Registration opens when complete deadline-based settings are published. Confirm all event details first.' : edition.is_qa ? 'Archiving removes the previous setup from the current workspace. All records are preserved.' : 'This removes the edition from the current workspace.'}</p>
        {action==='archive'&&edition.is_qa&&<label className="block text-sm font-medium">Reason for archiving<textarea className={input} required minLength={10} maxLength={500} placeholder="e.g. Previous setup is no longer needed." value={form.data.reason} onChange={e=>form.setData('reason',e.target.value)} rows={3}/></label>}{Object.values(form.errors).map((error,i) => <p key={i} role="alert" className="text-sm text-red-700">{error}</p>)}
        <div className="mt-3 flex gap-2"><button className={primary} disabled={form.processing}>Confirm {action}</button><button type="button" className={secondary} onClick={close}>Cancel</button></div>
    </form>;
}

export default function CongressEditions({ editions, nextEditionNumber }: { editions: Edition[]; nextEditionNumber: number }) {
    const [editor,setEditor] = useState<number | 'new' | null>(null);
    const [details,setDetails]=useState<number|null>(null);
    const [transition,setTransition] = useState<{id:number; action:'publish'|'archive'} | null>(null);
    const [query,setQuery] = useState('');
    const [status,setStatus] = useState('all');
    const selected = editions.find(e => e.id === editor);
    const filtered = editions.filter(e => (status === 'all' || e.status === status) && `${e.title} ${e.year} ${e.edition_number} ${e.theme ?? ''}`.toLowerCase().includes(query.toLowerCase()));
    return <>
        <Head title="Congress Editions"/>
        <main className="min-h-full space-y-5 bg-background p-4 text-brand-deep md:p-7">
            <div className="flex flex-wrap items-start justify-between gap-3"><div><p className="text-xs font-semibold uppercase tracking-widest text-primary">Administration</p><h1 className="flex items-center gap-2 text-2xl font-bold"><CalendarDays className="size-6 shrink-0 text-primary" aria-hidden="true"/>Congress Editions</h1><p className="mt-1 text-sm text-muted-foreground">Manage congress information, schedules and settings.</p></div><div className="flex flex-wrap gap-2"><button className={primary} onClick={() => {setEditor('new'); setTransition(null);}}><Plus className="mr-1 inline size-4" aria-hidden="true"/>Create edition</button></div></div>
            <div className="grid gap-3 sm:grid-cols-3">{[['Official editions',editions.filter(e => !e.is_qa).length],['Current edition',editions.find(e => e.is_current)?.title ?? 'None'],['Archived official editions',editions.filter(e => !e.is_qa && e.status === 'archived').length]].map(([label,value]) => <div key={label} className="rounded-xl border border-border bg-card p-4"><p className="text-sm text-muted-foreground">{label}</p><p className="mt-1 text-2xl font-bold">{value}</p></div>)}</div>
            {editor !== null && <TaskDialog title={editor==='new'?'Create congress':'Edit congress'} description="Enter the official congress information." open={true} onOpenChange={v=>{if(!v)setEditor(null)}}><Editor key={editor} edition={selected} nextEditionNumber={nextEditionNumber} close={() => setEditor(null)}/></TaskDialog>}
            <div className="flex flex-wrap gap-3"><label className="flex-1 text-sm">Search editions<input className={input} placeholder="e.g. congress year or theme" value={query} onChange={e => setQuery(e.target.value)}/></label><div role="group" aria-label="Edition status" className="flex flex-wrap items-end gap-2">{['all','draft','published','archived'].map(value=><button key={value} type="button" aria-pressed={status===value} className={`${secondary} capitalize ${status===value?'bg-primary text-primary-foreground':'hover:bg-accent'}`} onClick={()=>setStatus(value)}>{value==='all'?'All editions':value}</button>)}</div></div>
            {filtered.length === 0 && <p className="rounded-xl border border-border bg-card p-6 text-sm text-muted-foreground">No matching congress editions.</p>}
            {filtered.map(e => <article key={e.id} className="rounded-xl border border-border bg-card p-5"><div className="flex flex-wrap items-start justify-between gap-3"><div><p className="text-xs font-medium text-muted-foreground">Edition {e.edition_number} · {e.year}{e.is_qa ? ' · Previous setup' : ''}</p><h2 className="text-lg font-semibold">{e.title}</h2><p className="mt-1 text-sm text-muted-foreground">{e.theme || 'Theme not configured'}</p></div><span className="rounded-full bg-muted px-3 py-1 text-xs font-semibold capitalize">{e.status}{e.is_current ? ' · Current' : ''}</span></div>
                <dl className="my-4 grid gap-3 text-sm sm:grid-cols-3"><div><dt className="text-muted-foreground">{!e.congress_date && e.legacy_date_range ? 'Recorded dates (legacy)' : 'Congress date'}</dt><dd>{e.congress_date || (e.legacy_date_range ? `${e.legacy_date_range.start_date ?? 'Unknown'} to ${e.legacy_date_range.end_date ?? 'Unknown'} (official date unconfirmed)` : 'Not configured')}</dd></div><div><dt className="text-muted-foreground">Venue</dt><dd>{e.venue || 'Not configured'}</dd></div><div><dt className="text-muted-foreground">Capacity</dt><dd>{e.capacity ?? 'Not configured'}</dd></div></dl>
                <TaskDialog title={e.title} description="Congress details" trigger={<button type="button" className="mb-3 mrit-workspace-action">View details</button>}><dl className="mrit-detail-list"><div><Building2 aria-hidden="true"/><dt>Host</dt><dd>{e.host_institution || 'Not configured'}</dd></div><div><MapPin aria-hidden="true"/><dt>Address</dt><dd>{e.venue_address || 'Not configured'}</dd></div><div><AlignLeft aria-hidden="true"/><dt>About</dt><dd className="whitespace-pre-wrap">{e.description || 'Not configured'}</dd></div></dl></TaskDialog>
                <div className="flex flex-wrap gap-2"><Link href={`${base}/${e.id}/settings`} className={secondary}>{e.status === 'archived' ? 'View settings' : 'Configure congress'}</Link>{e.status === 'draft' && <><button className={secondary} onClick={() => {setEditor(e.id);setTransition(null);window.scrollTo({top:0,behavior:'smooth'});}}>Edit draft</button><button className={secondary} onClick={() => {setEditor(null);setTransition({id:e.id,action:'publish'});}}>Publish</button></>}{e.status === 'published' && e.is_current && <button type="button" className={secondary} onClick={()=>setDetails(e.id)}><Pencil className="mr-1 inline size-4" aria-hidden="true"/>Edit congress details</button>}{e.status === 'published' && <button className={secondary} onClick={() => {setEditor(null);setTransition({id:e.id,action:'archive'});}}>{e.is_qa ? 'Archive previous setup' : 'Archive'}</button>}</div>
                {details===e.id&&<TaskDialog title="Edit congress details" description={e.title} open onOpenChange={v=>{if(!v)setDetails(null)}}><PublishedDetails edition={e} close={()=>setDetails(null)}/></TaskDialog>}
                {transition?.id === e.id && <TaskDialog title={transition.action==='publish'?'Publish congress':'Archive congress'} description={e.title} open={true} onOpenChange={v=>{if(!v)setTransition(null)}}><Transition key={`${e.id}-${transition.action}`} edition={e} action={transition.action} close={() => setTransition(null)}/></TaskDialog>}
            </article>)}
        </main>
    </>;
}
CongressEditions.layout = { breadcrumbs: [{ title: 'Congress Editions', href: base }] };
