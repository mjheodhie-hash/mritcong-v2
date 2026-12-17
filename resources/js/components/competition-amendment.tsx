import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import TaskDialog from '@/components/task-dialog';

type Member = {id:number;name:string;role:'contestant'|'coach'};
// Live roster projection includes the congress identity; saved amendment snapshots do not.
type RosterMember = Member & {congress_attendee_id:string|null};
type Amendment = {
 id:number;public_id:string;status:'pending'|'approved'|'rejected';settlement_status:'none'|'required';
 previous_due:number;proposed_due:number;previous_verified:number;reason:string;decision_reason:string|null;
 requester:string;reviewer:string|null;requested_at:string;decided_at:string|null;evidence_submission_id:number;
 supplement_claim_id:number|null;submitted_amount_centavos:number|null;submitted_reference:string|null;
 provider_name:string|null;account_name:string|null;account_number:string|null;
 proposal:{operation:'add'|'replace';old_member:number|null;role:Member['role'];name:string;before:Member[]};
};
export type AmendmentEntry = {
 id:number;reference_code:string;roster_revision:string;roster_members:RosterMember[];amount_due_centavos:number;verified_centavos:number;
 amendments:{history:Amendment[];contact_verified:boolean;fee_basis:'per_entry'|'per_contestant';fee_centavos:number;methods:{id:number;label:string}[]};
};
const input='block w-full rounded-lg border p-2';
const button='rounded-lg bg-primary px-4 py-2 font-semibold text-primary-foreground disabled:opacity-50';
const money=(n:number)=>'PHP '+(n/100).toFixed(2);
function Errors({errors}:{errors:Record<string,string|undefined>}) {
 return <div role="alert">{Object.entries(errors).map(([key,message])=><p className="text-sm text-destructive" key={key}>{message}</p>)}</div>;
}
function RequestForm({entry,close}:{entry:AmendmentEntry;close:()=>void}){
 const form=useForm({revision:entry.roster_revision,operation:'replace',old_member:'',role:'contestant',attendee_code:'',reason:'',confirmed:false,evidence:null as File|null,payment_method_id:'',payment_reference:'',payment_amount:'',receipt:null as File|null});
 const delta=form.data.operation==='add'&&form.data.role==='contestant'&&entry.amendments.fee_basis==='per_contestant'?entry.amendments.fee_centavos:0;
 return <form className="space-y-3" onSubmit={e=>{e.preventDefault();form.transform(data=>delta?data:{...data,payment_method_id:'',payment_reference:'',payment_amount:'',receipt:null});form.post('/manage/competitions/'+entry.id+'/amendments',{forceFormData:true,preserveScroll:true,onSuccess:close});}}>
  <label className="block">Change type<select className={input} value={form.data.operation} onChange={e=>form.setData('operation',e.target.value)}><option value="replace">Replace a member</option><option value="add">Add a member</option></select></label>
  {form.data.operation==='replace'?<label className="block">Member to replace <span className="text-destructive">*</span><select required className={input} value={form.data.old_member} onChange={e=>form.setData('old_member',e.target.value)}><option value="">Choose current member</option>{entry.roster_members.map(m=><option key={m.id} value={m.id}>{m.name} ({m.role})</option>)}</select></label>:<label className="block">Role<select className={input} value={form.data.role} onChange={e=>form.setData('role',e.target.value)}><option value="contestant">Contestant</option><option value="coach">Coach</option></select></label>}
  <label className="block">New confirmed attendee code <span className="text-destructive">*</span><input required className={input} maxLength={40} value={form.data.attendee_code} onChange={e=>form.setData('attendee_code',e.target.value)}/></label>
  <div className="rounded-lg border p-3 text-sm"><p>Current fee: {money(entry.amount_due_centavos)}</p><p>Currently verified: {money(entry.verified_centavos)}</p><p>Proposed fee: {money(entry.amount_due_centavos+delta)}</p><p className="font-semibold">Additional payment: {money(delta)}</p><p>The server checks the original rules and final amount.</p></div>
  {delta>0&&<fieldset className="space-y-2 rounded-lg border p-3"><legend className="font-semibold">Supplemental payment</legend><p className="text-sm">Use a separate receipt. A different Competition Committee member must verify this payment. Overpayments cannot be approved here.</p><label className="block">Authorized payment method<select required className={input} value={form.data.payment_method_id} onChange={e=>form.setData('payment_method_id',e.target.value)}><option value="">Choose payment method</option>{entry.amendments.methods.map(m=><option key={m.id} value={m.id}>{m.label}</option>)}</select></label><label className="block">Receipt reference<input required className={input} maxLength={255} value={form.data.payment_reference} onChange={e=>form.setData('payment_reference',e.target.value)}/></label><label className="block">Actual paid amount (PHP)<input required inputMode="decimal" className={input} value={form.data.payment_amount} onChange={e=>form.setData('payment_amount',e.target.value)}/></label><label className="block">Separate receipt<input required type="file" accept="application/pdf,image/*" className={input} onChange={e=>form.setData('receipt',e.target.files?.[0]??null)}/></label></fieldset>}
  <label className="block">Reason for change <span className="text-destructive">*</span><textarea required minLength={10} maxLength={1000} className={input} value={form.data.reason} onChange={e=>form.setData('reason',e.target.value)}/></label>
  <label className="block">Signed authorization and current privacy acknowledgment (PDF) <span className="text-destructive">*</span><input required type="file" accept="application/pdf" className={input} onChange={e=>form.setData('evidence',e.target.files?.[0]??null)}/></label>
  <label className="flex items-start gap-2"><input type="checkbox" checked={form.data.confirmed} onChange={e=>form.setData('confirmed',e.target.checked)}/>I confirm the documented change and the current participant and representative privacy acknowledgments.</label>
  <Errors errors={form.errors}/><button className={button} disabled={!form.data.confirmed||form.processing}>Request amendment</button>
 </form>;
}
function DecisionForm({entry,amendment,close}:{entry:AmendmentEntry;amendment:Amendment;close:()=>void}){
 const form=useForm({decision:'approved',reason:'',confirmed:false,documents_confirmed:false,payment_confirmed:false,verified_reference:'',verified_amount:'',verified_paid_at:''});
 const paid=amendment.supplement_claim_id!==null, approving=form.data.decision==='approved';
 return <form className="space-y-3" onSubmit={e=>{e.preventDefault();form.post('/manage/competitions/'+entry.id+'/amendments/'+amendment.id+'/decision',{preserveScroll:true,onSuccess:close});}}>
  <label className="block">Decision<select className={input} value={form.data.decision} onChange={e=>form.setData('decision',e.target.value)}><option value="approved">Approve amendment</option><option value="rejected">Decline amendment</option></select></label>
  {approving&&<label className="flex gap-2"><input type="checkbox" checked={form.data.documents_confirmed} onChange={e=>form.setData('documents_confirmed',e.target.checked)}/>I reviewed the entire current roster, the original submissions and the signed authorization.</label>}
  {paid&&<p className="text-sm font-medium">A different committee member must decide this payment-changing amendment. Declining keeps the submitted payment evidence on hold for authorized reconciliation.</p>}
  {paid&&approving&&<fieldset className="space-y-2 rounded-lg border p-3"><legend className="font-semibold">Independently verify supplemental payment</legend>
  <label>Verified transaction reference<input required className={input} value={form.data.verified_reference} onChange={e=>form.setData('verified_reference',e.target.value)}/></label>
  <label>Verified amount (PHP)<input required className={input} inputMode="decimal" value={form.data.verified_amount} onChange={e=>form.setData('verified_amount',e.target.value)}/></label>
  <label>Actual payment time (Philippine time)<input required type="datetime-local" className={input} value={form.data.verified_paid_at} onChange={e=>form.setData('verified_paid_at',e.target.value)}/></label>
  <label className="flex gap-2"><input type="checkbox" checked={form.data.payment_confirmed} onChange={e=>form.setData('payment_confirmed',e.target.checked)}/>I independently checked the payment account, exact amount, transaction details and original receipt.</label></fieldset>}
  <label className="block">Decision reason <span className="text-destructive">*</span><textarea required minLength={10} maxLength={1000} className={input} value={form.data.reason} onChange={e=>form.setData('reason',e.target.value)}/></label>
  <label className="flex gap-2"><input type="checkbox" checked={form.data.confirmed} onChange={e=>form.setData('confirmed',e.target.checked)}/>I confirm this amendment decision.</label><Errors errors={form.errors}/><button className={button} disabled={form.processing||!form.data.confirmed||(approving&&(!form.data.documents_confirmed||(paid&&!form.data.payment_confirmed)))}>Save amendment decision</button>
 </form>;
}
export default function CompetitionAmendment({entry,close}:{entry:AmendmentEntry;close:()=>void}){
 const [mode,setMode]=useState<'history'|'request'>('history');
 const [decision,setDecision]=useState<number|null>(null);
 const pending=entry.amendments.history.find(a=>a.status==='pending');
 const held=entry.amendments.history.some(a=>a.settlement_status==='required');
 return <TaskDialog title="Approved entry amendments" description={entry.reference_code} open={true} onOpenChange={open=>{if(!open)close();}}>
  <p className="text-sm">The current approved roster remains effective until a new amendment is approved. Original approval and payments are preserved.</p>
  <section className="rounded-lg border p-3"><h3 className="font-semibold">Current approved roster</h3><ul className="list-disc pl-5">{entry.roster_members.map(m=><li key={m.id}>{m.name} ({m.role})</li>)}</ul></section>
  {mode==='history'&&!pending&&!held&&entry.amendments.contact_verified&&<button type="button" className={button} onClick={()=>setMode('request')}>Request roster change</button>}
  {!entry.amendments.contact_verified&&<p className="text-sm">This entry has no original verified contact. A new amendment cannot be requested.</p>}
  {held&&<p className="rounded-lg border p-3 text-sm font-medium">Payment reconciliation required. Do not issue a refund, transfer or new amendment through this page. Contact the authorized organizer.</p>}
  {mode==='request'&&<RequestForm entry={entry} close={close}/>}
  {entry.amendments.history.map(a=><section key={a.id} className="space-y-2 rounded-lg border p-3">
   <h3 className="font-semibold">Amendment {a.status==='pending'?'awaiting review':a.status==='rejected'?'declined':'approved'}</h3>
   <p className="text-xs text-muted-foreground">Reference: {a.public_id}</p><p>{a.proposal.operation==='replace'?'Replace '+(a.proposal.before.find(m=>Number(m.id)===Number(a.proposal.old_member))?.name??'prior member')+' with':'Add'} {a.proposal.name} ({a.proposal.role})</p>
   <p className="text-sm">Requested by {a.requester} · {new Date(a.requested_at).toLocaleString('en-PH',{timeZone:'Asia/Manila'})}</p><p className="break-words">{a.reason}</p>
   <p>Previous due: {money(a.previous_due)} · Proposed due: {money(a.proposed_due)}</p><p>Additional amount: {money(a.proposed_due-a.previous_due)}</p>
   <a className="mrit-workspace-action" href={'/manage/competitions/'+entry.id+'/submission/'+a.evidence_submission_id}>Download authorization</a>
   {a.supplement_claim_id&&<div className="space-y-1"><p>{a.provider_name} · {a.account_name} · {a.account_number}</p><p>Submitted: {a.submitted_reference} · {money(a.submitted_amount_centavos??0)}</p><a className="mrit-workspace-action" href={'/manage/competitions/'+entry.id+'/amendments/'+a.id+'/receipt'}>Download supplemental receipt</a></div>}
   {a.reviewer&&<p className="break-words">Decision by {a.reviewer}: {a.decision_reason}</p>}
   {a.status==='pending'&&decision!==a.id&&<button className={button} type="button" onClick={()=>setDecision(a.id)}>Review amendment</button>}
   {a.status==='pending'&&decision===a.id&&<DecisionForm entry={entry} amendment={a} close={close}/>}
  </section>)}
 </TaskDialog>;
}
