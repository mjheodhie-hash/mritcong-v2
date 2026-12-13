import WorkspaceBack from '@/components/workspace-back';
import TaskDialog from '@/components/task-dialog';
import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';

const base = '/admin/congress-editions';
const types = { bank_transfer: 'Bank transfer', e_wallet: 'E-wallet', cash: 'In-person payment', other: 'Other' } as const;
type MethodType = keyof typeof types;
type Method = { id: number; method_type: MethodType; provider_name: string; account_name: string | null; account_number: string | null; instructions: string | null; is_active: boolean; sort_order: number; qr_url: string | null };
type Props = { edition: { id: number; title: string; status: string }; selectedVersion: number | null; selectedStatus: string | null; draftVersion: number | null; versions: { version: number; status: string }[]; editable: boolean; revision: string; methods: Method[] };
const panel = 'rounded-xl border border-border bg-card p-5 space-y-4';
const input = 'mt-1 w-full rounded-md border border-input bg-card px-3 py-2 text-sm text-foreground';
const primary = 'rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground disabled:opacity-50';
const secondary = 'rounded-md border border-input px-4 py-2 text-sm font-medium';

function MethodForm({ props, method, close }: { props: Props; method: Method | null; close: () => void }) {
    const form = useForm({ revision: props.revision, method_type: method?.method_type ?? 'e_wallet' as MethodType, provider_name: method?.provider_name ?? 'GCash', account_name: method?.account_name ?? '', account_number: method?.account_number ?? '', instructions: method?.instructions ?? '', is_active: method?.is_active ?? false, sort_order: method?.sort_order ?? 0, qr: null as File | null, remove_qr: false, reason: '', password: '', confirmed: false });
    const [customProvider,setCustomProvider]=useState(!!method && !['GCash','RCBC','In-person payment'].includes(method.provider_name));
    const gcash=form.data.method_type==='e_wallet'&&form.data.provider_name.trim().toLowerCase()==='gcash';
    function save(e: FormEvent) {
        e.preventDefault();
        form.transform(data=>({...data,qr:gcash?data.qr:null,remove_qr:!gcash||data.remove_qr}));
        form.post(`${base}/${props.edition.id}/payment-methods${method ? `/${method.id}` : ''}`, { forceFormData: true, preserveScroll: true, onSuccess: close, onFinish: () => form.reset('password') });
    }
    return <form onSubmit={save} className={panel}>
        <h2 className="text-lg font-semibold">{method ? 'Edit draft payment method' : 'Add payment method'}</h2>
        <p className="text-sm text-muted-foreground">Enter only an authorized receiving account. Never enter a password, PIN, OTP or online banking credential into payment instructions or account fields.</p>
        <div className="grid gap-4 md:grid-cols-2">
            <fieldset className="space-y-2"><legend className="text-sm font-medium">Method type</legend>{customProvider?<div className="flex flex-wrap gap-2">{Object.entries(types).map(([key,label])=><button type="button" key={key} aria-pressed={form.data.method_type===key} className={form.data.method_type===key?primary:secondary} onClick={()=>form.setData('method_type',key as MethodType)}>{label}</button>)}</div>:<p className="rounded-md border bg-muted/30 p-2 text-sm">{types[form.data.method_type]}</p>}</fieldset>
            <div className="space-y-2"><fieldset className="space-y-2"><legend className="text-sm font-medium">Payment provider</legend><div className="flex flex-wrap gap-2">{['GCash','RCBC','In-person payment','custom'].map(name=><button type="button" key={name} aria-pressed={name===(customProvider?'custom':form.data.provider_name)} className={`${secondary} ${name===(customProvider?'custom':form.data.provider_name)?'bg-primary text-primary-foreground':'hover:bg-accent'}`} onClick={()=>{setCustomProvider(name==='custom');form.setData(data=>({...data,provider_name:name==='custom'?'':name,method_type:name==='GCash'?'e_wallet':name==='RCBC'?'bank_transfer':name==='In-person payment'?'cash':data.method_type,account_name:name==='In-person payment'?'':data.account_name,account_number:name==='In-person payment'?'':data.account_number,qr:null,remove_qr:false}));}}>{name==='custom'?'Other provider':name}</button>)}</div></fieldset>{customProvider&&<label className="text-sm font-medium">Provider name<input className={input} required maxLength={255} placeholder="e.g. authorized bank or e-wallet" value={form.data.provider_name} onChange={e=>form.setData('provider_name',e.target.value)}/></label>}</div>
            <label className="text-sm font-medium">Receiving account name<input className={input} maxLength={255} placeholder="e.g. Authorized account holder" value={form.data.account_name} onChange={e => form.setData('account_name',e.target.value)}/></label>
            <label className="text-sm font-medium">Receiving account number or identifier<input className={input} maxLength={255} placeholder="e.g. 09XXXXXXXXX or bank account number" value={form.data.account_number} onChange={e => form.setData('account_number',e.target.value)} autoComplete="off"/></label>
            <label className="text-sm font-medium">Display order<input className={input} required type="number" min={0} max={10000} placeholder="e.g. 1" value={form.data.sort_order} onChange={e => form.setData('sort_order',Number(e.target.value))}/></label>
            <label className="flex items-center gap-2 self-end pb-2 text-sm"><input type="checkbox" checked={form.data.is_active} onChange={e => form.setData('is_active',e.target.checked)}/> Active in this settings version</label>
        </div>
        <p className="text-xs text-muted-foreground">GCash, RCBC and in-person payment are the standard choices. For in-person payments, provide the organizer’s receipt instructions. Bank account fields are optional. Other providers can be added by the administrator when authorized. Only active methods in the published settings appear to guests. Enter real account details before publishing. Only GCash supports a payment QR.</p>
        <label className="block text-sm font-medium">Payment instructions<textarea rows={4} className={input} maxLength={10000} placeholder="e.g. Include the transaction reference and upload the receipt." value={form.data.instructions} onChange={e => form.setData('instructions',e.target.value)}/></label>
        {gcash&&method?.qr_url && <div className="space-y-2"><p className="text-sm">Current QR image</p><img src={method.qr_url} alt="Current authorized payment QR" className="max-h-48 max-w-full rounded border bg-card"/><label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.data.remove_qr} disabled={!!form.data.qr} onChange={e => form.setData('remove_qr',e.target.checked)}/> Remove QR from this draft method</label></div>}
        {gcash&&<label className="block text-sm font-medium">{method?.qr_url ? 'Replace QR image (optional)' : 'Payment QR image (optional)'}<input type="file" className={input} accept=".png,.apng,.jpg,.jpeg,.jpe,.jfif,.gif,.bmp,.webp,.avif,.tif,.tiff,.heic,.heif" disabled={form.data.remove_qr} onChange={e => form.setData('qr',e.target.files?.[0] ?? null)}/><span className="block text-xs text-muted-foreground">JPEG, PNG, GIF, BMP, WebP, AVIF, TIFF or HEIC/HEIF, maximum 5 MB, 64–2048 pixels per side. Verify that the QR leads to the intended receiving account before publication.</span></label>}
        <label className="block text-sm font-medium">Reason for change<textarea className={input} required maxLength={1000} placeholder="e.g. Organizer approved new receiving details" value={form.data.reason} onChange={e => form.setData('reason',e.target.value)}/></label>
        <label className="block text-sm font-medium">Current MRITCONG password<input type="password" autoComplete="current-password" className={input} required placeholder="Enter your current password" value={form.data.password} onChange={e => form.setData('password',e.target.value)}/></label>
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.data.confirmed} onChange={e => form.setData('confirmed',e.target.checked)}/> I confirm these are authorized payment details.</label>
        {Object.entries(form.errors).map(([k,v]) => <p key={k} role="alert" className="text-sm text-red-700">{k}: {v}</p>)}
        <div className="flex flex-wrap gap-2"><button className={primary} disabled={form.processing || !form.data.confirmed}>Save draft method</button><button type="button" className={secondary} disabled={form.processing} onClick={close}>Cancel</button></div>
    </form>;
}

export default function EditionPaymentMethods(props: Props) {
    const {edition, selectedVersion, selectedStatus, versions, editable, methods, revision} = props;
    const [editing, setEditing] = useState<number | 'new' | null>(null);
    const [previewId,setPreviewId] = useState<number | null>(null);
    const [search,setSearch] = useState('');
    const [filter,setFilter] = useState<'all'|'active'|'inactive'>('all');
    const preview = methods.find(m=>m.id===previewId);
    const visible = methods.filter(m=>`${m.provider_name} ${types[m.method_type]} ${m.account_name??''}`.toLowerCase().includes(search.trim().toLowerCase()) && (filter==='all'||m.is_active===(filter==='active')));
    const method = typeof editing === 'number' ? methods.find(m => m.id === editing) : null;
    const url = `${base}/${edition.id}/payment-methods`;
    return <><Head title="Payment Methods"/><main className="min-h-full space-y-5 bg-background p-4 text-brand-deep md:p-7">
        <WorkspaceBack href={`${base}/${edition.id}/settings`}/>
        <header><p className="text-xs font-semibold uppercase tracking-widest text-[#1C8C02]">Edition configuration</p><h1 className="text-2xl font-bold">Payment Methods</h1><p className="text-sm text-muted-foreground">{edition.title} · {edition.status}</p></header>
        <section className={panel}><div className="flex flex-wrap items-center justify-between gap-3"><div><h2 className="font-semibold">{selectedVersion === null ? 'No settings version' : `Settings version ${selectedVersion} · ${selectedStatus}`}</h2><p className="text-sm text-muted-foreground">Manual payment configuration only. No payments or emails are processed here.</p></div>{editable && <button className={primary} onClick={() => setEditing('new')}>Add payment method</button>}</div>
        {versions.length > 0 && <details><summary className="cursor-pointer text-sm text-muted-foreground">Settings history</summary><div className="mt-3 flex flex-wrap gap-2">{versions.map(v => <Link key={v.version} href={`${url}?version=${v.version}`} className={secondary} onClick={() => {setEditing(null);setPreviewId(null);}}>Version {v.version} · {v.status}</Link>)}</div></details>}
        {!editable && <p className="text-sm text-muted-foreground">{edition.status === 'archived' ? 'Historical edition · read only.' : 'Save or select a settings draft before configuring payment methods. Published and retired versions are read only.'}</p>}</section>
        {editable && (editing === 'new' || method) && <TaskDialog title={editing==='new'?'Add payment method':'Edit payment method'} description={edition.title} open onOpenChange={v=>{if(!v)setEditing(null)}}><MethodForm key={`${revision}-${editing}`} props={props} method={method ?? null} close={() => setEditing(null)}/></TaskDialog>}
        <section className={panel}>
            <div className="flex flex-wrap items-end gap-3"><label className="min-w-0 flex-1 text-sm font-medium">Search payment methods<input className={input} type="search" placeholder="Provider or account name" value={search} onChange={e=>setSearch(e.target.value)}/></label><div role="group" aria-label="Payment status" className="flex flex-wrap gap-2">{(['all','active','inactive'] as const).map(k=><button key={k} type="button" aria-pressed={filter===k} className={filter===k?primary:secondary} onClick={()=>setFilter(k)}>{k==='all'?'All':k==='active'?'Active':'Inactive'}</button>)}</div></div>
            <p className="text-sm text-muted-foreground" role="status">{visible.length} of {methods.length} methods · {methods.filter(m=>m.is_active).length} active</p>
            {visible.length===0?<p className="rounded-lg border border-dashed p-4 text-sm text-muted-foreground">{methods.length?'No matching payment methods.':'No receiving accounts have been configured.'}</p>:<div className="divide-y rounded-lg border border-border">{visible.map(m=><article key={m.id} className="flex flex-wrap items-center justify-between gap-3 p-3 hover:bg-muted/40"><div className="min-w-0 flex-1"><h2 className="break-words font-semibold">{m.provider_name}</h2><p className="text-sm text-muted-foreground">{types[m.method_type]} · {m.is_active?'Active':'Inactive'}{m.qr_url?' · QR available':''}</p></div><div className="flex flex-wrap gap-2"><button type="button" className={secondary} onClick={()=>setPreviewId(m.id)}>Preview</button>{editable&&<button type="button" className={secondary} onClick={()=>setEditing(m.id)}>Edit</button>}</div></article>)}</div>}
        </section>
        {preview&&<TaskDialog title={`${preview.provider_name} payment details`} description="Preview of the selected settings version. This does not initiate a payment." open onOpenChange={v=>{if(!v)setPreviewId(null)}}><dl className="grid gap-3 text-sm sm:grid-cols-2"><div><dt className="text-muted-foreground">Receiving account</dt><dd className="break-words font-medium">{preview.account_name??'Not configured'}</dd></div><div><dt className="text-muted-foreground">Account identifier</dt><dd className="break-all font-medium">{preview.account_number??'Not configured'}</dd></div></dl><div className="rounded-lg border p-3"><h3 className="text-sm font-semibold">Instructions</h3><p className="mt-1 whitespace-pre-wrap break-words text-sm">{preview.instructions??'No instructions recorded.'}</p></div>{preview.qr_url&&preview.provider_name.trim().toLowerCase()==='gcash'&&<div className="space-y-2"><img src={preview.qr_url} alt="Authorized payment QR" className="mx-auto max-h-64 max-w-full rounded border bg-card"/><a href={preview.qr_url} target="_blank" rel="noopener noreferrer" className="inline-block text-sm text-primary underline">Open QR at full size</a></div>}{editable&&<button type="button" className={primary} onClick={()=>{setPreviewId(null);setEditing(preview.id)}}>Edit payment method</button>}</TaskDialog>}
    </main></>;
}
EditionPaymentMethods.layout = { breadcrumbs: [{title:'Congress Editions',href:base},{title:'Payment Methods'}] };
