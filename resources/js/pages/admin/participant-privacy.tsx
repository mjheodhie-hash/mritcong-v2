import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import PolicyDocument from '@/components/policy-document';
import PolicyRichEditor from '@/components/policy-rich-text';

type Policy={id:number;title:string;content:string;content_hash:string;version:number;status:string;published_at:string|null};
type Legacy=Omit<Policy,'content_hash'>&{audience:string;congress_edition_id:number|null};
type Props={policies:{registration:Policy[];personnel:Policy[]};legacyRegistration:Legacy[]};
const registrationDraft="MRITCONG-RICH-V1\n[{\"tag\":\"h2\",\"children\":[\"Registration Privacy Notice\"]},{\"tag\":\"h2\",\"children\":[\"Purpose and scope\"]},{\"tag\":\"p\",\"children\":[\"The MIMAROPA Regional IT Congress organizers use MRITCONG to receive and manage individual, bulk and competition registrations, verify payments, issue QR tickets, record attendance, collect evaluation feedback and issue certificates.\"]},{\"tag\":\"h2\",\"children\":[\"Information collected\"]},{\"tag\":\"p\",\"children\":[\"The system collects the information needed for the activity, including names, contact information, institution, participant role, registration details, payment reference and receipt where payment is required, competition requirements, attendance and evaluation records. A group representative must be authorized to provide each member’s full name, personal email address, participant role and contact number, must share this notice with those members, and obtain any required permissions. Do not submit passwords, PINs, one-time codes or unrelated sensitive information.\"]},{\"tag\":\"h2\",\"children\":[\"Use and access\"]},{\"tag\":\"p\",\"children\":[\"Information is used to process and verify registrations and payments, coordinate congress activities, prevent duplicate or unauthorized access, communicate important updates, prepare reports and issue certificates. Public registrants verify their contact email. Each attendee verifies their own registered email to use the common evaluation page. Short-lived verification codes must not be shared. Eligible attendees can receive their certificate through verified personal email or protected PDF access. Access is limited to authorized organizers and committee members according to their duties. Service providers used for hosting and email delivery process information as needed for those services.\"]},{\"tag\":\"h2\",\"children\":[\"Protection and retention\"]},{\"tag\":\"p\",\"children\":[\"The organizers use access controls, secure connections and activity records to protect information. Payment receipts, QR tickets and private access codes must not be shared publicly. Information is retained only as necessary for congress administration, accountability and applicable obligations, then handled according to the organizer's approved retention and disposal procedures.\"]},{\"tag\":\"h2\",\"children\":[\"Your rights and questions\"]},{\"tag\":\"p\",\"children\":[\"You may request access to or correction of your information and raise privacy concerns with the congress organizers through the DWCC School of Information and Technology: Chenee A. Naluz, 0915-545-8832, schoolofit@dwcc.edu.ph, https://www.facebook.com/sit.dwcc.edu.ph. This is the organizer contact; privacy requests will be referred to the authorized institutional privacy officer. Requests for deletion, restriction or objection will be reviewed in accordance with applicable privacy requirements and legitimate recordkeeping obligations.\"]},{\"tag\":\"h2\",\"children\":[\"Acknowledgment\"]},{\"tag\":\"p\",\"children\":[\"Read this notice before submitting registration information. Your acknowledgment records that the notice was presented to you. Registration terms and payment or refund rules are provided separately.\"]}]";
const title='MRITCONG Privacy Notice';
const prefix='MRITCONG-RICH-V1\n';
function suggestedNotice(){
    const nodes=JSON.parse(registrationDraft.slice(prefix.length));
    nodes[0]={tag:'h2',children:[title]};
    nodes.push({tag:'h2',children:['Personnel accounts and access']},{tag:'p',children:['For authorized organizers and committee members, the system also processes account names, email addresses, role assignments, authentication and recovery information, privacy acknowledgments, and activity records. These support secure personnel access, account administration, accountability, and investigation of incidents. Passwords are stored as hashes and must not be shared. Access is restricted according to duties. Personnel can request corrections and raise privacy concerns through the organizer contact above.']},{tag:'p',children:['This notice applies to participants, representatives, competition entrants and personnel. A new version must be acknowledged where required before continuing.']});
    return prefix+JSON.stringify(nodes);
}
function Editor({history,personnel,legacy}:{history:Policy[];personnel:Policy[];legacy:Legacy[]}){
    const current=history.find(p=>p.status==='published'&&p.title===title);
    const draft=history[0]?.status==='draft'?history[0]:undefined;
    const [reset,setReset]=useState(0);
    const [loaded,setLoaded]=useState<string|null>(null);
    const suggested=!current&&!draft;
    const initial=draft?.content??current?.content??suggestedNotice();
    const form=useForm({audience:'unified',content:initial,base_version:history[0]?.version??0,draft_hash:draft?.content_hash??null});
    function submit(operation:'draft'|'publish'){
        if(operation==='publish'&&!window.confirm('Publish this notice for participants and personnel? Existing acknowledgments will be preserved, and personnel must acknowledge the new version.'))return;
        form.transform(data=>({...data,operation}));
        form.post('/admin/registration-privacy',{preserveScroll:true});
    }
    return <div className="space-y-5"><form className="space-y-4" onSubmit={e=>e.preventDefault()}>
        <p className="text-sm">One notice for participants, representatives and personnel, including registration, evaluation and certificates. Previous acknowledgments remain on record.</p>
        {!current&&<p role="status" className="rounded-lg border p-3 text-sm">The existing notices continue to apply until this combined notice is published. Review the full content against the organizer’s actual practices before publishing.</p>}
        <p className="text-sm">{current?'Published · Version '+current.version:'Combined notice not yet published'}{draft?' · Unpublished changes':''}</p>
        <div className="flex flex-wrap gap-2"><button type="button" className="rounded-md border px-3 py-2" onClick={()=>{if(window.confirm('Replace the editor contents with the suggested combined notice? Published versions remain unchanged.')){const next=suggestedNotice();setLoaded(next);form.setData('content',next);setReset(v=>v+1);}}}>Load suggested combined notice</button></div>
        <PolicyRichEditor key={reset} initial={loaded??initial} onChange={content=>form.setData('content',content)}/>
        <p className="text-sm text-muted-foreground">Review the organizer contact and all privacy practices. Drafts are not visible to registrants or personnel.</p>
        {Object.values(form.errors).map((v,i)=><p key={i} role="alert" className="text-sm text-red-700">{v}</p>)}
        <div className="flex flex-wrap gap-2"><button type="button" disabled={form.processing||(!form.isDirty&&!suggested)||!form.data.content.trim()||form.data.content.length>20000} className="rounded-lg border px-4 py-2 font-semibold disabled:opacity-50" onClick={()=>submit('draft')}>Save draft</button><button type="button" disabled={form.processing||(!form.isDirty&&!draft&&!suggested)||!form.data.content.trim()||form.data.content.length>20000} className="rounded-lg bg-primary px-4 py-2 font-semibold text-primary-foreground disabled:opacity-50" onClick={()=>submit('publish')}>Publish notice</button></div>
    </form><section className="space-y-3"><h2 className="font-heading text-lg font-bold">Version history (read-only)</h2>{[...history,...personnel,...legacy].map(p=><details key={p.id} className="rounded-lg border p-3"><summary className="font-semibold">{p.title} · Version {p.version} · {p.status==='retired'?'Previous version':p.status}</summary><div className="mt-3"><PolicyDocument content={p.content}/></div></details>)}</section></div>;
}
export default function ParticipantPrivacy({policies,legacyRegistration}:Props){
    const latest=policies.registration[0];
    return <><Head title="Privacy Notice"/><div className="mx-auto max-w-4xl space-y-5 p-4 sm:p-6"><h1 className="font-heading text-3xl font-bold">Privacy Notice</h1><p className="text-muted-foreground">Manage the single notice for MRITCONG.</p><Editor key={`${latest?.id??0}-${latest?.content_hash??''}-${latest?.status??''}`} history={policies.registration} personnel={policies.personnel} legacy={legacyRegistration}/></div></>;
}
