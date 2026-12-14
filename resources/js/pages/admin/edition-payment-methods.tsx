import WorkspaceBack from '@/components/workspace-back';
import TaskDialog from '@/components/task-dialog';
import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';

const base = '/admin/congress-editions';
const types = { bank_transfer: 'Bank transfer', e_wallet: 'E-wallet', cash: 'In-person payment', other: 'Other' } as const;
type MethodType = keyof typeof types;
type Method = { id: number; method_type: MethodType; provider_name: string; account_name: string | null; account_number: string | null; instructions: string | null; sort_order: number; qr_url: string | null };
type Props = { edition: { id: number; title: string; status: string }; selectedVersion: number | null; selectedStatus: string | null; draftVersion: number | null; versions: { version: number; status: string }[]; editable: boolean; revision: string; methods: Method[] };
const panel = 'rounded-xl border border-border bg-card p-5 space-y-4';
const input = 'mt-1 w-full rounded-md border border-input bg-card px-3 py-2 text-sm text-foreground';
const primary = 'rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground disabled:opacity-50';
const secondary = 'rounded-md border border-input px-4 py-2 text-sm font-medium';

function MethodForm({ props, method, close }: { props: Props; method: Method | null; close: () => void }) {
    const form = useForm({ revision: props.revision, method_type: method?.method_type ?? 'e_wallet' as MethodType, provider_name: method?.provider_name ?? 'GCash', account_name: method?.account_name ?? '', account_number: method?.account_number ?? '', qr: null as File | null, remove_qr: false, confirmed: false });
    const [customProvider,setCustomProvider]=useState(!!method && !['GCash','RCBC','In-person payment'].includes(method.provider_name));
    const supportsQr=(form.data.method_type==='e_wallet'&&form.data.provider_name.trim().toLowerCase()==='gcash')||(form.data.method_type==='bank_transfer'&&form.data.provider_name.trim().toLowerCase()==='rcbc');
    function save(e: FormEvent) {
        e.preventDefault();
        form.transform(data=>({...data,qr:supportsQr?data.qr:null,remove_qr:!supportsQr||data.remove_qr}));
        form.post(`${base}/${props.edition.id}/payment-methods${method ? `/${method.id}` : ''}`, { forceFormData: true, preserveScroll: true, onSuccess: close });
    }
    return <form onSubmit={save} className="space-y-4">
        <p className="text-sm text-muted-foreground">Use an authorized receiving account. Never enter a PIN, OTP or password.</p>
        <div className="grid gap-4 md:grid-cols-2">
            <fieldset className="space-y-2"><legend className="text-sm font-medium">Method type</legend>{customProvider?<div className="flex flex-wrap gap-2">{Object.entries(types).filter(([key])=>key!=='other').map(([key,label])=><button type="button" key={key} aria-pressed={form.data.method_type===key} className={form.data.method_type===key?primary:secondary} onClick={()=>form.setData('method_type',key as MethodType)}>{label}</button>)}</div>:<p className="rounded-md border bg-muted/30 p-2 text-sm">{types[form.data.method_type]}</p>}</fieldset>
            <div className="space-y-2"><fieldset className="space-y-2"><legend className="text-sm font-medium">Payment provider</legend><div className="flex flex-wrap gap-2">{['GCash','RCBC','In-person payment','custom'].map(name=><button type="button" key={name} aria-pressed={name===(customProvider?'custom':form.data.provider_name)} className={`${secondary} ${name===(customProvider?'custom':form.data.provider_name)?'bg-primary text-primary-foreground':'hover:bg-accent'}`} onClick={()=>{setCustomProvider(name==='custom');form.setData(data=>({...data,provider_name:name==='custom'?'':name,method_type:name==='GCash'?'e_wallet':name==='RCBC'?'bank_transfer':name==='In-person payment'?'cash':data.method_type,account_name:name==='In-person payment'?'':data.account_name,account_number:name==='In-person payment'?'':data.account_number,qr:null,remove_qr:false}));}}>{name==='custom'?'Other provider':name}</button>)}</div></fieldset>{customProvider&&<label className="text-sm font-medium">Provider name<input className={input} required maxLength={255} placeholder="e.g. authorized bank or e-wallet" value={form.data.provider_name} onChange={e=>form.setData('provider_name',e.target.value)}/></label>}</div>
            <label className="text-sm font-medium">Receiving account name<input className={input} maxLength={255} placeholder="e.g. Authorized account holder" value={form.data.account_name} onChange={e => form.setData('account_name',e.target.value)}/></label>
            <label className="text-sm font-medium">Receiving account number or identifier<input className={input} maxLength={255} placeholder="e.g. 09XXXXXXXXX or bank account number" value={form.data.account_number} onChange={e => form.setData('account_number',e.target.value)} autoComplete="off"/></label>

        </div>
        {supportsQr&&method?.qr_url && <div className="space-y-2"><p className="text-sm">Current QR image</p><img src={method.qr_url} alt="Current authorized payment QR" className="max-h-48 max-w-full rounded border bg-card"/><label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.data.remove_qr} disabled={!!form.data.qr} onChange={e => form.setData('remove_qr',e.target.checked)}/> Remove QR</label></div>}
        {supportsQr&&<label className="block text-sm font-medium">{method?.qr_url ? 'Replace QR image (optional)' : 'Payment QR image (optional)'}<input type="file" className={input} accept=".png,.apng,.jpg,.jpeg,.jpe,.jfif,.gif,.bmp,.webp,.avif,.tif,.tiff,.heic,.heif" disabled={form.data.remove_qr} onChange={e => form.setData('qr',e.target.files?.[0] ?? null)}/><span className="block text-xs text-muted-foreground">Image up to 5 MB, 64–2048 px per side. Check the receiving account.</span></label>}
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.data.confirmed} onChange={e => form.setData('confirmed',e.target.checked)}/> I confirm these are authorized payment details.</label>
        {Object.entries(form.errors).map(([k,v]) => <p key={k} role="alert" className="text-sm text-red-700">{k}: {v}</p>)}
        <div className="flex flex-wrap gap-2"><button className={primary} disabled={form.processing || !form.data.confirmed}>Save payment method</button><button type="button" className={secondary} disabled={form.processing} onClick={close}>Cancel</button></div>
    </form>;
}

function OrderForm({props,close}:{props:Props;close:()=>void}) {
    const form=useForm({revision:props.revision,ids:props.methods.map(m=>m.id),confirmed:false});
    const [drag,setDrag]=useState<number|null>(null);
    const move=(id:number,index:number)=>{const ids=form.data.ids.filter(x=>x!==id);ids.splice(index,0,id);form.setData('ids',ids);};
    return <form className="space-y-3" onSubmit={e=>{e.preventDefault();form.post(`${base}/${props.edition.id}/payment-methods/reorder`,{preserveScroll:true,onSuccess:close});}}>
        <div className="max-h-[45vh] overflow-auto divide-y rounded-lg border">{form.data.ids.map((id,i)=>{const method=props.methods.find(m=>m.id===id);return <div key={id} draggable={!form.processing} onDragStart={e=>{setDrag(id);e.dataTransfer.setData('text/plain',String(id));e.dataTransfer.effectAllowed='move';}} onDragEnd={()=>setDrag(null)} onDragOver={e=>{e.preventDefault();e.dataTransfer.dropEffect='move';}} onDrop={e=>{e.preventDefault();if(drag!==null&&drag!==id)move(drag,i);setDrag(null);}} className="flex cursor-grab items-center gap-3 p-3"><span aria-hidden="true">⋮⋮</span><span className="flex-1">{method?.provider_name}</span><button type="button" className={secondary} aria-label={`Move ${method?.provider_name} up`} disabled={i===0||form.processing} onClick={()=>move(id,i-1)}>↑</button><button type="button" className={secondary} aria-label={`Move ${method?.provider_name} down`} disabled={i===form.data.ids.length-1||form.processing} onClick={()=>move(id,i+1)}>↓</button></div>;})}</div>
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.data.confirmed} onChange={e=>form.setData('confirmed',e.target.checked)}/> I confirm this order.</label>
        {Object.values(form.errors).map((error,i)=><p key={i} role="alert" className="text-sm text-destructive">{error}</p>)}
        <button className={primary} disabled={!form.data.confirmed||form.processing}>Save order</button>
    </form>;
}

export default function EditionPaymentMethods(props: Props) {
    const {edition, editable, methods, revision} = props;
    const [editing, setEditing] = useState<number | 'new' | null>(null);
    const [ordering,setOrdering]=useState(false);
    const [previewId,setPreviewId] = useState<number | null>(null);
    const [search,setSearch] = useState('');
    const [removing,setRemoving]=useState<Method|null>(null);
    const removal=useForm({revision,confirmed:false});
    const openRemove=(m:Method)=>{removal.setData({revision,confirmed:false});removal.clearErrors();setRemoving(m);};
    const preview = methods.find(m=>m.id===previewId);
    const visible = methods.filter(m=>`${m.provider_name} ${types[m.method_type]} ${m.account_name??''}`.toLowerCase().includes(search.trim().toLowerCase()));
    const method = typeof editing === 'number' ? methods.find(m => m.id === editing) : null;
    return <><Head title="Payment Methods"/><main className="min-h-full space-y-5 bg-background p-4 text-brand-deep md:p-7">
        <WorkspaceBack href={`${base}/${edition.id}/settings`}/>
        <header><p className="text-xs font-semibold uppercase tracking-widest text-[#1C8C02]">Edition configuration</p><h1 className="text-2xl font-bold">Payment Methods</h1><p className="text-sm text-muted-foreground">{edition.title} · {edition.status}</p></header>
        <div className="flex flex-wrap items-center justify-between gap-3"><span className="text-sm text-muted-foreground">{editable?'Draft payment methods':'Read only. Save a settings draft to edit.'}</span>{editable&&<div className="flex gap-2">{methods.length>1&&<button className={secondary} onClick={()=>setOrdering(true)}>Reorder</button>}<button className={primary} onClick={()=>setEditing('new')}>Add payment method</button></div>}</div>
        {ordering&&editable&&<TaskDialog title="Arrange payment methods" description="Drag rows or use the arrow buttons, then save." open onOpenChange={v=>{if(!v)setOrdering(false)}}><OrderForm key={revision} props={props} close={()=>setOrdering(false)}/></TaskDialog>}
        {editable && (editing === 'new' || method) && <TaskDialog title={editing==='new'?'Add payment method':'Edit payment method'} description={edition.title} open onOpenChange={v=>{if(!v)setEditing(null)}}><MethodForm key={`${revision}-${editing}`} props={props} method={method ?? null} close={() => setEditing(null)}/></TaskDialog>}
        <section className={panel}>
            <div className="flex flex-wrap items-end gap-3"><label className="min-w-0 flex-1 text-sm font-medium">Search payment methods<input className={input} type="search" placeholder="Provider or account name" value={search} onChange={e=>setSearch(e.target.value)}/></label></div>
            <p className="text-sm text-muted-foreground" role="status">{visible.length} of {methods.length} methods</p>
            {visible.length===0?<p className="rounded-lg border border-dashed p-4 text-sm text-muted-foreground">{methods.length?'No matching payment methods.':'No receiving accounts have been configured.'}</p>:<div className="divide-y rounded-lg border border-border">{visible.map(m=><article key={m.id} className="flex flex-wrap items-center justify-between gap-3 p-3 hover:bg-muted/40"><div className="min-w-0 flex-1"><h2 className="break-words font-semibold">{m.provider_name}</h2><p className="text-sm text-muted-foreground">{types[m.method_type]}{m.qr_url?' · QR available':''}</p></div><div className="flex flex-wrap gap-2"><button type="button" className={secondary} onClick={()=>setPreviewId(m.id)}>Preview</button>{editable&&<><button type="button" className={secondary} onClick={()=>setEditing(m.id)}>Edit</button><button type="button" className={`${secondary} text-destructive`} onClick={()=>openRemove(m)}>Remove</button></>}</div></article>)}</div>}
        </section>
        {removing&&<TaskDialog title={`Remove ${removing.provider_name}?`} description="This method will no longer be offered after publishing these settings. Previous payments remain unchanged." open onOpenChange={v=>{if(!v&&!removal.processing)setRemoving(null)}}><form className="space-y-3" onSubmit={e=>{e.preventDefault();removal.delete(`${base}/${edition.id}/payment-methods/${removing.id}`,{preserveScroll:true,onSuccess:()=>setRemoving(null)});}}><label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={removal.data.confirmed} onChange={e=>removal.setData('confirmed',e.target.checked)}/> I confirm removal.</label>{Object.values(removal.errors).map((error,i)=><p key={i} role="alert" className="text-sm text-destructive">{error}</p>)}<div className="flex gap-2"><button className="rounded-md bg-destructive px-4 py-2 text-sm font-medium text-white disabled:opacity-50" disabled={removal.processing||!removal.data.confirmed}>Remove payment method</button><button type="button" className={secondary} disabled={removal.processing} onClick={()=>setRemoving(null)}>Cancel</button></div></form></TaskDialog>}
        {preview&&<TaskDialog title={`${preview.provider_name} payment details`} description="Receiving account preview." open onOpenChange={v=>{if(!v)setPreviewId(null)}}><dl className="grid gap-3 text-sm sm:grid-cols-2"><div><dt className="text-muted-foreground">Receiving account</dt><dd className="break-words font-medium">{preview.account_name??'Not configured'}</dd></div><div><dt className="text-muted-foreground">Account identifier</dt><dd className="break-all font-medium">{preview.account_number??'Not configured'}</dd></div></dl>{preview.qr_url&&<div className="space-y-2"><img src={preview.qr_url} alt="Authorized payment QR" className="mx-auto max-h-64 max-w-full rounded border bg-card"/><a href={preview.qr_url} target="_blank" rel="noopener noreferrer" className="inline-block text-sm text-primary underline">Open QR at full size</a></div>}{editable&&<button type="button" className={primary} onClick={()=>{setPreviewId(null);setEditing(preview.id)}}>Edit payment method</button>}</TaskDialog>}
    </main></>;
}
EditionPaymentMethods.layout = { breadcrumbs: [{title:'Congress Editions',href:base},{title:'Payment Methods'}] };
