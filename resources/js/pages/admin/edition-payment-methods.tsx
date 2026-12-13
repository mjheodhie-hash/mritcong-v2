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
            <label className="text-sm font-medium">Method type<select disabled={!customProvider} className={input} value={form.data.method_type} onChange={e => form.setData('method_type',e.target.value as MethodType)}>{Object.entries(types).map(([key,label]) => <option key={key} value={key}>{label}</option>)}</select></label>
            <div className="space-y-2"><label className="text-sm font-medium">Payment provider<select className={input} value={customProvider?'custom':form.data.provider_name} onChange={e=>{const name=e.target.value;setCustomProvider(name==='custom');form.setData(data=>({...data,provider_name:name==='custom'?'':name,method_type:name==='GCash'?'e_wallet':name==='RCBC'?'bank_transfer':name==='In-person payment'?'cash':data.method_type,account_name:name==='In-person payment'?'':data.account_name,account_number:name==='In-person payment'?'':data.account_number,qr:null,remove_qr:false}));}}><option value="GCash">GCash</option><option value="RCBC">RCBC</option><option value="In-person payment">In-person payment (organizer receipt)</option><option value="custom">Add another provider…</option></select></label>{customProvider&&<label className="text-sm font-medium">Provider name<input className={input} required maxLength={255} placeholder="e.g. authorized bank or e-wallet" value={form.data.provider_name} onChange={e=>form.setData('provider_name',e.target.value)}/></label>}</div>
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
    const method = typeof editing === 'number' ? methods.find(m => m.id === editing) : null;
    const url = `${base}/${edition.id}/payment-methods`;
    return <><Head title="Payment Methods"/><main className="min-h-full space-y-5 bg-background p-4 text-brand-deep md:p-7">
        <Link href={`${base}/${edition.id}/settings`} className="text-sm mrit-workspace-action">Back to Edition Settings</Link>
        <header><p className="text-xs font-semibold uppercase tracking-widest text-[#1C8C02]">Edition configuration</p><h1 className="text-2xl font-bold">Payment Methods</h1><p className="text-sm text-muted-foreground">{edition.title} · {edition.status}</p></header>
        <section className={panel}><div className="flex flex-wrap items-center justify-between gap-3"><div><h2 className="font-semibold">{selectedVersion === null ? 'No settings version' : `Settings version ${selectedVersion} · ${selectedStatus}`}</h2><p className="text-sm text-muted-foreground">Manual payment configuration only. No payments or emails are processed here.</p></div>{editable && <button className={primary} onClick={() => setEditing('new')}>Add payment method</button>}</div>
        {versions.length > 0 && <div className="flex flex-wrap gap-2">{versions.map(v => <Link key={v.version} href={`${url}?version=${v.version}`} className={secondary} onClick={() => setEditing(null)}>Version {v.version} · {v.status}</Link>)}</div>}
        {!editable && <p className="text-sm text-muted-foreground">{edition.status === 'archived' ? 'Historical edition · read only.' : 'Save or select a settings draft before configuring payment methods. Published and retired versions are read only.'}</p>}</section>
        {editable && (editing === 'new' || method) && <MethodForm key={`${revision}-${editing}`} props={props} method={method ?? null} close={() => setEditing(null)}/>}
        {methods.length === 0 ? <section className={panel}><h2 className="font-semibold">No payment methods recorded</h2><p className="text-sm text-muted-foreground">No receiving accounts or QR images have been assigned to this version.</p></section> : methods.map(m => <section key={m.id} className={panel}><div className="flex items-start justify-between gap-3"><div><h2 className="font-semibold">{m.provider_name}</h2><p className="text-sm text-muted-foreground">{types[m.method_type]} · {m.is_active ? 'Active' : 'Inactive'} · Order {m.sort_order}</p></div>{editable && <button className={secondary} onClick={() => setEditing(m.id)}>Edit</button>}</div><div className="grid gap-4 sm:grid-cols-2"><div><p className="text-xs text-muted-foreground">Account name</p><p className="break-words text-sm">{m.account_name ?? 'Not configured'}</p></div><div><p className="text-xs text-muted-foreground">Account identifier</p><p className="break-all text-sm">{m.account_number ?? 'Not configured'}</p></div></div><p className="whitespace-pre-wrap break-words text-sm">{m.instructions ?? 'No instructions recorded.'}</p>{m.qr_url && m.provider_name.trim().toLowerCase()==='gcash'&&<a href={m.qr_url} target="_blank" rel="noopener noreferrer" className="inline-block text-primary underline"><img src={m.qr_url} alt="GCash payment QR — open full size" className="max-h-40 max-w-full rounded border bg-card"/>View full-size QR</a>}</section>)}
    </main></>;
}
EditionPaymentMethods.layout = { breadcrumbs: [{title:'Congress Editions',href:base},{title:'Payment Methods'}] };
