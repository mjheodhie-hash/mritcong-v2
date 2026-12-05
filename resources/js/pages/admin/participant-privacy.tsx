import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import PolicyDocument from '@/components/policy-document';
import PolicyRichEditor from '@/components/policy-rich-text';

type Policy={id:number;title:string;content:string;content_hash:string;version:number;status:string;published_at:string|null};
type Legacy=Omit<Policy,'content_hash'>&{audience:string;congress_edition_id:number|null};
type Audience='registration'|'personnel';
type Props={policies:Record<Audience,Policy[]>;legacyRegistration:Legacy[]};
const titles={registration:'Registration Privacy Policy',personnel:'Personnel Privacy Policy'};
function Editor({audience,history,legacy}:{audience:Audience;history:Policy[];legacy:Legacy[]}){
    const current=history.find(p=>p.status==='published');
    const draft=history[0]?.status==='draft'?history[0]:undefined;
    const initial=draft?.content??(audience==='registration'&&current?.title!==titles.registration?'':current?.content??'');
    const form=useForm({audience,content:initial,base_version:history[0]?.version??0,draft_hash:draft?.content_hash??null});
    const [preview,setPreview]=useState(true);
    function submit(operation:'draft'|'publish'){
        form.transform(data=>({...data,operation}));
        form.post('/admin/registration-privacy',{preserveScroll:true});
    }
    return <div className="space-y-5"><form className="space-y-4" onSubmit={e=>e.preventDefault()}>
        <p className="text-sm">{audience==='registration'?'Applies to Individual, Bulk and Competition Registration.':'Applies to all personnel, including the System Administrator.'} Published versions and acknowledgments remain in history.</p>
        {audience==='registration'&&current?.title!==titles.registration&&<p role="status" className="rounded-lg border p-3 text-sm">Review existing notices below and write one unified policy. Existing notices remain effective until you publish the replacement.</p>}
        <p className="text-sm">Current version: {current?.version??'Not published'} · Saved draft: {draft?.version??'None'}</p>
        <PolicyRichEditor initial={initial} onChange={content=>form.setData('content',content)}/>
        <p className="text-sm text-muted-foreground">Use the formatting toolbar. Pasted content is plain text. Save a draft to retain unfinished edits. Drafts are not visible to registrants or personnel.</p>
        <button type="button" className="rounded-lg border px-3 py-2 text-sm" onClick={()=>setPreview(!preview)}>{preview?'Hide preview':'Show preview'}</button>
        {preview&&<section className="rounded-xl border bg-card p-4"><h2 className="mb-4 font-heading text-lg font-bold">Policy preview</h2><PolicyDocument content={form.data.content}/></section>}
        {Object.values(form.errors).map((v,i)=><p key={i} className="text-sm text-red-700" role="alert">{v}</p>)}
        <div className="flex flex-wrap gap-2"><button type="button" disabled={form.processing||!form.isDirty||!form.data.content.trim()||form.data.content.length>20000} className="rounded-lg border px-4 py-2 font-semibold disabled:opacity-50" onClick={()=>submit('draft')}>Save draft</button><button type="button" disabled={form.processing||(!form.isDirty&&!draft)||form.data.content.length>20000} className="rounded-lg bg-primary px-4 py-2 font-semibold text-primary-foreground disabled:opacity-50" onClick={()=>submit('publish')}>Publish policy</button></div>
    </form><section className="space-y-3"><h2 className="font-heading text-lg font-bold">Version history</h2>{history.length?history.map(p=><details key={p.id} className="rounded-lg border p-3"><summary className="font-semibold">{p.title} · Version {p.version} · {p.status==='published'?'Published':p.status==='retired'?'Previous version':p.status}</summary><div className="mt-3"><PolicyDocument content={p.content}/></div></details>):<p className="text-sm text-muted-foreground">No published versions.</p>}</section>
    {audience==='registration'&&legacy.length>0&&<section className="space-y-3"><h2 className="font-heading text-lg font-bold">Legacy registration notices (read-only)</h2>{legacy.map(p=><details key={p.id} className="rounded-lg border p-3"><summary>{p.title} · v{p.version} · {p.congress_edition_id?`Edition record ${p.congress_edition_id}`:'Global'} · {p.status}</summary><PolicyDocument content={p.content}/></details>)}</section>}</div>;
}
export default function ParticipantPrivacy({policies,legacyRegistration}:Props){
    const [audience,setAudience]=useState<Audience>('registration');
    return <><Head title="Privacy Policies"/><div className="mx-auto max-w-4xl space-y-5 p-4 sm:p-6"><h1 className="font-heading text-3xl font-bold">Privacy Policies</h1><p className="text-muted-foreground">Manage the two privacy policies used throughout MRITCONG.</p><div className="flex flex-wrap gap-2">{(['registration','personnel'] as const).map(a=><button key={a} type="button" aria-pressed={audience===a} className={`rounded-lg border px-3 py-2 text-sm font-semibold ${audience===a?'bg-primary text-primary-foreground':''}`} onClick={()=>setAudience(a)}>{titles[a]}</button>)}</div><Editor key={`${audience}-${policies[audience][0]?.id??0}-${policies[audience][0]?.content_hash??''}-${policies[audience][0]?.status??''}`} audience={audience} history={policies[audience]} legacy={legacyRegistration}/></div></>;
}
