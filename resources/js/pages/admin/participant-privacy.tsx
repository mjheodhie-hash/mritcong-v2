import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import PolicyDocument from '@/components/policy-document';
type Policy={id:number;title:string;content:string;version:number;status:string;published_at:string|null};
type Audience='participant'|'representative';
type Props={policies:Record<Audience,Policy[]>};
function Editor({audience,history}:{audience:Audience;history:Policy[]}){
 const current=history.find(p=>p.status==='published');
 const form=useForm({audience,content:current?.content??'',base_version:history[0]?.version??0,approved:false,current_password:'',reason:''});
 const [preview,setPreview]=useState(true);
 return <div className="space-y-5"><form className="space-y-4" onSubmit={e=>{e.preventDefault();form.post('/admin/registration-privacy',{preserveScroll:true,onSuccess:()=>form.reset('current_password','approved','reason')});}}>
 <p className="text-sm">Current version: {current?.version??'Not published'}. Enter the exact organizer-approved privacy notice. Publishing keeps previous versions and their acknowledgments.</p>
 <label className="block font-semibold">Policy content<textarea className="mt-2 min-h-64 w-full rounded-xl border bg-white p-3 text-sm" required maxLength={20000} value={form.data.content} onChange={e=>form.setData('content',e.target.value)}/></label>
 <p className="text-sm text-muted-foreground">Formatting: start a heading with #, use **bold text**, and begin lists with - or numbers. HTML is displayed as text.</p><button type="button" className="rounded-lg border px-3 py-2 text-sm" onClick={()=>setPreview(!preview)}>{preview?'Hide preview':'Show preview'}</button>
 {preview&&<section className="rounded-xl border bg-card p-4"><h2 className="mb-4 font-heading text-lg font-bold">Policy preview</h2><PolicyDocument content={form.data.content}/></section>}
 <label className="block text-sm font-semibold">Reason for publishing<input required maxLength={1000} className="mt-1 w-full rounded-lg border p-2" value={form.data.reason} onChange={e=>form.setData('reason',e.target.value)}/></label>
 <label className="block text-sm font-semibold">Current password<input required type="password" autoComplete="current-password" className="mt-1 w-full rounded-lg border p-2" value={form.data.current_password} onChange={e=>form.setData('current_password',e.target.value)}/></label>
 <label className="flex gap-2 text-sm"><input type="checkbox" required checked={form.data.approved} onChange={e=>form.setData('approved',e.target.checked)}/>The authorized organizer has approved this exact notice.</label>
 {Object.values(form.errors).map((v,i)=><p key={i} className="text-sm text-red-700" role="alert">{v}</p>)}
 <button disabled={form.processing||!form.data.approved} className="rounded-lg bg-primary px-4 py-2 font-semibold text-primary-foreground disabled:opacity-50">Publish privacy notice</button></form>
 <section className="space-y-3"><h2 className="font-heading text-lg font-bold">Version history</h2>{history.length?history.map(p=><details key={p.id} className="rounded-lg border p-3"><summary className="font-semibold">Version {p.version} · {p.status==='published'?'Published':p.status==='retired'?'Previous version':p.status}</summary><div className="mt-3"><PolicyDocument content={p.content}/></div></details>):<p className="text-sm text-muted-foreground">No published versions.</p>}</section></div>;
}
export default function ParticipantPrivacy({policies}:Props){const [audience,setAudience]=useState<Audience>('participant');return <><Head title="Registration Privacy"/><div className="mx-auto max-w-4xl space-y-5 p-4 sm:p-6"><h1 className="font-heading text-3xl font-bold">Registration Privacy</h1><p className="text-muted-foreground">Manage approved privacy notices for participants and group representatives.</p><div className="flex flex-wrap gap-2">{(['participant','representative'] as const).map(a=><button key={a} type="button" aria-pressed={audience===a} className={`rounded-lg border px-3 py-2 text-sm font-semibold ${audience===a?'bg-primary text-primary-foreground':''}`} onClick={()=>setAudience(a)}>{a==='participant'?'Participant Privacy':'Representative Privacy'}</button>)}</div><Editor key={`${audience}-${policies[audience][0]?.id??0}`} audience={audience} history={policies[audience]}/></div></>;}
