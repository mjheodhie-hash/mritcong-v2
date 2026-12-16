import { validContactNumber } from '@/lib/workflow-presentation';
import ChoiceField from '@/components/choice-field';
import RegistrationProgress from '@/components/registration-progress';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import PublicLayout from '@/layouts/public-layout';
import AppLayout from '@/layouts/app-layout';
import { ExtraQuestions, DraftAnswerSummary, type Question, type Answers } from '@/components/registration-questions';
import AgreementCheck from '@/components/agreement-check';
import PolicyDocument from '@/components/policy-document';

type Institution = { id: number; name: string; abbreviation: string | null };
type Method = { id: number; method_type: string; provider_name: string; account_name: string | null; account_number: string | null; instructions: string; qr: string | null };
type Config = { questions:Question[]; title: string; revision: string; fee: number; policy: { title: string; version: number; content: string }; terms: string; refund: string; institutions: Institution[]; methods: Method[]; receiptLimit: number; evidenceLimit:number };
type Props = { verifiedEmail:string|null; internal:boolean; walkIn:boolean; configuration: Config | null; agreed: boolean; ticketKey: string | null; completed: { reference: string } | null };
const input = 'mt-1 block w-full rounded-lg border border-border bg-card px-3 py-2 text-sm focus-visible:outline-2 focus-visible:outline-ring';
const primary = 'mrit-button mrit-button--primary disabled:cursor-not-allowed disabled:opacity-50';
const money = (c: number) => new Intl.NumberFormat('en-PH', { style:'currency', currency:'PHP' }).format(c/100);
function Field({label,children,error,required=false}:{label:string;children:ReactNode;error?:string;required?:boolean}) {
    return <label className="block text-sm font-semibold">{label}{required&&<span aria-hidden="true" className="ml-1 text-destructive">*</span>}{children}{error && <span role="alert" className="mt-1 block text-sm text-red-700">{error}</span>}</label>;
}
function Notice({title,content,close}:{title:string;content:string;close:()=>void}) {
    const dialog=useRef<HTMLDialogElement>(null);
    useEffect(()=>{ const el=dialog.current; if(el && !el.open) el.showModal(); return ()=>{if(el?.open)el.close();};},[]);
    return <dialog ref={dialog} onCancel={close} className="m-auto max-h-[85dvh] w-[min(92vw,680px)] rounded-2xl border border-border bg-card p-0 shadow-xl backdrop:bg-black/40">
        <div className="sticky top-0 flex items-center justify-between gap-4 border-b bg-card p-4"><h2 className="font-heading text-xl font-bold">{title}</h2><button type="button" className="rounded-md border px-3 py-1" onClick={close}>Close</button></div>
        <div className="p-5"><PolicyDocument content={content}/></div>
    </dialog>;
}
function Agreements({c,internal,path}:{c:Config;internal:boolean;path:string}) {
    const form=useForm({revision:c.revision,privacy:false,terms:false,refund:false});
    const [notice,setNotice]=useState<{title:string;content:string}|null>(null);
    const unified=c.policy.content===c.terms&&c.policy.content===c.refund;
    const agreements=[{key:'privacy' as const,title:unified?'Terms and Privacy Notice':c.policy.title,content:c.policy.content},{key:'terms' as const,title:'Registration Terms and Conditions',content:c.terms},{key:'refund' as const,title:'No-refund Policy',content:c.refund}].filter(a=>!unified||a.key==='privacy');
    return <form className="space-y-4" onSubmit={e=>{e.preventDefault();form.post(path+'/acknowledge');}}>
        <h2 className="font-heading text-xl font-bold">Before you register</h2><p>{internal?'Verify the participant has signed the current policies before encoding their personal information.':'Read the privacy notice and registration agreements before entering your personal information.'}</p>
        {internal?agreements.map(a=><div key={a.key} className="rounded-xl border p-4"><div className="flex items-start gap-3"><input id={`agreement-${a.key}`} className="mt-1 size-4 accent-primary" type="checkbox" required checked={form.data[a.key]} onChange={e=>unified?form.setData({...form.data,privacy:e.target.checked,terms:e.target.checked,refund:e.target.checked}):form.setData(a.key,e.target.checked)}/><div><label htmlFor={`agreement-${a.key}`}>I verified the participant acknowledged the </label><button type="button" className="font-semibold text-primary underline" onClick={()=>setNotice(a)}>{a.title}</button>.</div></div>{form.errors[a.key]&&<p className="mt-2 text-sm text-red-700">{form.errors[a.key]}</p>}</div>):<AgreementCheck checked={form.data.privacy&&form.data.terms&&form.data.refund} onChange={checked=>form.setData({...form.data,privacy:checked,terms:checked,refund:checked})} documents={[c.policy,{title:'Registration terms',content:c.terms},{title:'Refund policy',content:c.refund}]} label="I agree to the" error={form.errors.privacy??form.errors.terms??form.errors.refund}/>}
        {form.errors.revision&&<p role="alert" className="text-red-700">{form.errors.revision}</p>}
        <button className={primary} disabled={form.processing||!form.data.privacy||!form.data.terms||!form.data.refund}>{internal?'Continue to registration':'Continue to email verification'}</button>
        {notice&&<Notice {...notice} close={()=>setNotice(null)}/>}
    </form>;
}
function RegistrationForm({c,keyValue,internal,path,verifiedEmail}:{verifiedEmail:string|null;c:Config;keyValue:string;internal:boolean;path:string}) {
    const form=useForm({ticket_key:keyValue,final_agreement:false,additional_answers:{} as Answers,full_name:'',email:verifiedEmail??'',contact_number:'',institution_id:'',other_institution:'',institution_address:'',role:'',role_detail:'',education_level:'',program:'',year_level:'',payment_method_id:'',payment_reference:'',receipt:null as File|null,internal_category:'',internal_reason:'',acknowledged_at:'',evidence_confirmed:false,evidence:null as File|null});
    const [review,setReview]=useState(false);
    const [schoolSearch,setSchoolSearch]=useState('');
    const contact=form.data.contact_number;
    const contactError=contact!==''&&!validContactNumber(contact)?'Enter a valid contact number (at least 7 digits).':undefined;
    const nameError=form.data.full_name!==''&&!form.data.full_name.trim()?'Enter your full name.':undefined;
    const method=c.methods.find(m=>String(m.id)===form.data.payment_method_id);
    const school=c.institutions.find(i=>String(i.id)===form.data.institution_id);
    const roles={student:'Student',faculty:'Faculty',professional:'Professional',other:'Other'};
    const submit=(event:FormEvent)=>{event.preventDefault();if(contactError||nameError){setReview(false);return;}if(!review){setReview(true);return;}if(!internal&&!form.data.final_agreement)return;form.post(path,{forceFormData:true,onError:()=>{setReview(false);form.setData('final_agreement',false);}});};
    const schoolList=c.institutions.filter(i=>i===school||`${i.name} ${i.abbreviation??''}`.toLowerCase().includes(schoolSearch.toLowerCase()));
    return <form onSubmit={submit} className="space-y-5">
        <h2 className="font-heading text-xl font-bold">{review?'Review your registration':'Registration information'}</h2>
        {Object.values(form.errors).length>0&&<div role="alert" className="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800">{Object.values(form.errors).map((e,i)=><p key={i}>{e}</p>)}</div>}
        <div hidden={review} className="space-y-4">
            <div className="grid gap-4 sm:grid-cols-2">
                <Field required label="Full name" error={nameError??form.errors.full_name}><input aria-invalid={!!nameError||!!form.errors.full_name} className={input} required maxLength={255} autoComplete="name" placeholder="e.g. Juan D. Cruz" value={form.data.full_name} onChange={e=>form.setData('full_name',e.target.value)}/></Field>
                <Field required label="Email address" error={form.errors.email}><input className={input} type="email" required readOnly={!internal} autoComplete="email" placeholder="e.g. juan@example.com" value={form.data.email} onChange={e=>form.setData('email',e.target.value)}/></Field>
                <Field required label="Contact number" error={contactError??form.errors.contact_number}><input aria-invalid={!!contactError||!!form.errors.contact_number} className={input} type="tel" required maxLength={40} autoComplete="tel" placeholder="e.g. 09XXXXXXXXX" value={form.data.contact_number} onChange={e=>form.setData('contact_number',e.target.value)}/></Field>
                <Field label="Find your school or institution"><input className={input} placeholder="e.g. Divine Word College of Calapan" value={schoolSearch} onChange={e=>setSchoolSearch(e.target.value)}/></Field>
                <Field required label="School or institution" error={form.errors.institution_id}><select className={input} required value={form.data.institution_id} onChange={e=>form.setData('institution_id',e.target.value)}><option value="">Select a school</option>{schoolList.map(i=><option key={i.id} value={i.id}>{i.name}</option>)}<option value="0">Other institution</option></select></Field>{form.data.institution_id==='0'&&<Field required label="Institution name" error={form.errors.other_institution}><input className={input} required maxLength={255} placeholder="Enter complete institution name" value={form.data.other_institution} onChange={e=>form.setData('other_institution',e.target.value)}/></Field>}
                <div><ChoiceField label="Participant type" required value={form.data.role} options={Object.entries(roles)} onChange={v=>form.setData(d=>({...d,role:v,education_level:'',program:'',year_level:'',role_detail:''}))}/>{form.errors.role&&<p role="alert" className="text-sm text-destructive">{form.errors.role}</p>}</div>
                <Field required label="School / Institution address" error={form.errors.institution_address}><input className={input} required maxLength={500} placeholder="e.g. Calapan City, Oriental Mindoro" value={form.data.institution_address} onChange={e=>form.setData('institution_address',e.target.value)}/></Field>
                {form.data.role==='student'?<><Field required label="Education level" error={form.errors.education_level}><select className={input} required value={form.data.education_level} onChange={e=>form.setData(d=>({...d,education_level:e.target.value,year_level:'',program:''}))}><option value="">Choose level</option>{[['junior_high','Junior High School'],['senior_high','Senior High School'],['undergraduate','College / Undergraduate'],['postgraduate','Postgraduate'],['other','Other']].map(([v,t])=><option key={v} value={v}>{t}</option>)}</select></Field><Field required={form.data.education_level!==''&&form.data.education_level!=='junior_high'} label="Program / Strand" error={form.errors.program}><input className={input} required={form.data.education_level!==''&&form.data.education_level!=='junior_high'} disabled={!form.data.education_level} maxLength={255} placeholder="e.g. BS Information Technology" value={form.data.program} onChange={e=>form.setData('program',e.target.value)}/></Field><Field required label="Year level" error={form.errors.year_level}><select className={input} required disabled={!form.data.education_level} value={form.data.year_level} onChange={e=>form.setData('year_level',e.target.value)}><option value="">Choose year</option>{(form.data.education_level==='junior_high'?['Grade 7','Grade 8','Grade 9','Grade 10']:form.data.education_level==='senior_high'?['Grade 11','Grade 12']:form.data.education_level==='other'?['Other']:['1st Year','2nd Year','3rd Year','4th Year','5th Year','Other']).map(v=><option key={v}>{v}</option>)}</select></Field></>:<Field required={form.data.role==='other'} label="Position or other role details" error={form.errors.role_detail}><input className={input} required={form.data.role==='other'} disabled={!form.data.role} maxLength={255} placeholder="e.g. Instructor" value={form.data.role_detail} onChange={e=>form.setData('role_detail',e.target.value)}/></Field>}
            </div>
            <ExtraQuestions questions={c.questions} answers={form.data.additional_answers} change={a=>form.setData('additional_answers',a)}/>
            {internal&&<section className="space-y-4 rounded-xl border bg-accent/30 p-4">
                <h3 className="font-heading text-lg font-bold">Staff-assisted registration details</h3><p className="text-sm">Authorized additions may be recorded after public registration closes through congress day. Verify the attendee’s signed agreements and organizer authorization. Walk-ins are not allowed. Registration remains pending until review.</p>
                <div><ChoiceField label="Reason category" required value={form.data.internal_category} options={[["prior_arrangement","Prior arrangement"],["timely_payment","Timely payment"],["technical_failure","Technical submission failure"],["organizer_authorized_addition","Organizer-authorized additional registration"]]} onChange={v=>form.setData('internal_category',v)}/>{form.errors.internal_category&&<p role="alert" className="text-sm text-destructive">{form.errors.internal_category}</p>}</div>
                <Field required label="Reason and authorization reference" error={form.errors.internal_reason}><textarea required minLength={10} maxLength={1000} className={input} placeholder="e.g. Approved arrangement and supporting details" value={form.data.internal_reason} onChange={e=>form.setData('internal_reason',e.target.value)}/></Field>
                <Field required label="Actual acknowledgment date/time (Philippine time)" error={form.errors.acknowledged_at}><input required type="datetime-local" className={input} value={form.data.acknowledged_at} onChange={e=>form.setData('acknowledged_at',e.target.value)}/></Field>
                <Field label={`Signed privacy, terms, refund and authorization evidence (PDF, max ${(c.evidenceLimit/1048576).toFixed(1)} MB)`} error={form.errors.evidence}><input required type="file" accept=".pdf" className={input} onChange={e=>form.setData('evidence',e.target.files?.[0]??null)}/></Field>
                <label className="flex items-start gap-2 text-sm"><input required type="checkbox" checked={form.data.evidence_confirmed} onChange={e=>form.setData('evidence_confirmed',e.target.checked)}/>I verified the actual attendee's identity, authorization and signed current agreements.</label>
            </section>}
            {c.fee===0?<p className="rounded-lg border p-4 font-semibold">Free registration. No payment or receipt is needed.</p>:<section className="space-y-4 rounded-xl border bg-accent/30 p-4">
                <h3 className="font-heading text-lg font-bold">Payment details</h3><p className="text-2xl font-bold text-primary">{money(c.fee)}</p>
                <div><ChoiceField label="Payment method" required value={form.data.payment_method_id} options={c.methods.map(m=>[String(m.id),m.provider_name+(m.account_name?' — '+m.account_name:'')] as const)} onChange={v=>form.setData('payment_method_id',v)}/>{form.errors.payment_method_id&&<p role="alert" className="text-sm text-destructive">{form.errors.payment_method_id}</p>}</div>
                {method&&<div className="rounded-lg border bg-card p-3"><p><strong>{method.provider_name}</strong></p>{method.method_type==='cash'?<p>Already paid in person? Upload your organizer-issued receipt. Do not pay again.</p>:<><p>Account name: {method.account_name}</p><p>Account number: {method.account_number}</p></>}{method.qr&&<a href={method.qr} target="_blank" rel="noopener noreferrer" className="mt-3 inline-block rounded-lg border bg-card p-2 text-sm font-medium text-primary"><img src={method.qr} alt="payment QR code" className="max-h-44 max-w-full rounded"/><span className="mt-2 block underline">Open full-size payment QR code</span></a>}</div>}
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field required label="Payment reference" error={form.errors.payment_reference}><input className={input} required placeholder="e.g. Reference number shown on receipt" value={form.data.payment_reference} onChange={e=>form.setData('payment_reference',e.target.value)}/></Field>
                </div>
                <Field label={`Receipt (PDF or image, max ${(c.receiptLimit/1048576).toFixed(1)} MB)`} error={form.errors.receipt}><input className={input} required type="file" accept=".pdf,.png,.apng,.jpg,.jpeg,.jpe,.jfif,.gif,.bmp,.webp,.avif,.tif,.tiff,.heic,.heif" onChange={e=>form.setData('receipt',e.target.files?.[0]??null)}/></Field>
                <p className="text-sm">No payment is processed on this website. Your receipt will be checked by the Registration Committee before approval.</p>
            </section>}
        </div>
        {review&&<div className="space-y-2 rounded-xl border p-4 text-sm break-words">{internal&&<><p><strong>Reason for staff assistance:</strong> {form.data.internal_category} — {form.data.internal_reason}</p><p><strong>Acknowledged:</strong> {form.data.acknowledged_at} (PHT)</p><p><strong>Signed evidence:</strong> {form.data.evidence?.name}</p></>}
            <p><strong>Name:</strong> {form.data.full_name}</p><p><strong>Email:</strong> {form.data.email}</p><p><strong>Contact:</strong> {form.data.contact_number}</p>
            <p><strong>Institution:</strong> {form.data.institution_id==='0'?form.data.other_institution:school?.name} — {form.data.institution_address}</p><p><strong>Participant type:</strong> {roles[form.data.role as keyof typeof roles]} — {form.data.role_detail||[form.data.education_level,form.data.program,form.data.year_level].filter(Boolean).join(" / ")}</p>
            <DraftAnswerSummary questions={c.questions} answers={form.data.additional_answers}/><p><strong>Fee:</strong> {money(c.fee)}</p>{c.fee>0&&<><p><strong>Payment method:</strong> {method?.provider_name}</p><p><strong>Reference:</strong> {form.data.payment_reference}</p><p>Receipt amount will be verified by the Registration Committee.</p><p><strong>Receipt:</strong> {form.data.receipt?.name}</p></>}
        </div>}
        {review&&!internal&&<AgreementCheck checked={form.data.final_agreement} onChange={value=>form.setData('final_agreement',value)} documents={[c.policy,{title:'Registration terms',content:c.terms},{title:'Refund policy',content:c.refund}]} label="I confirm that my registration details are accurate and acknowledge the" error={form.errors.final_agreement}/>}
        <div className="flex flex-wrap gap-3">{review&&<button type="button" className="mrit-button mrit-button--outline" onClick={()=>{setReview(false);form.setData('final_agreement',false);}}>Edit details</button>}<button className={primary} disabled={form.processing||(review&&!internal&&!form.data.final_agreement)}>{form.processing?'Submitting…':review?'Submit registration':'Review registration'}</button></div>
    </form>;
}
export default function IndividualRegistration({configuration:c,agreed,ticketKey,completed,internal,verifiedEmail}:Props) {
    const path=internal?'/manage/registrations/internal-individual':'/register/individual';
    const Layout=internal?AppLayout:PublicLayout;
    return <Layout><Head title="Individual Registration"/><section className="mrit-section"><div className="mrit-container max-w-3xl"><Link href={internal?"/manage/registrations":"/#register"} className="mrit-button mrit-button--outline">{internal?'Back to Registrations and Payments':'Back to Registration Options'}</Link><div className="my-5"><h1 className="font-heading text-3xl font-extrabold text-brand-deep">Individual Registration</h1>{internal&&<p className="mt-2 text-sm font-medium text-primary">Staff-assisted registration</p>}{c&&<p className="mt-2">{c.title}</p>}</div>{(c||completed)&&<RegistrationProgress internal={internal} step={completed?2:agreed&&ticketKey?1:0}/>}<article className="mrit-public-card">
        {completed?<div className="space-y-3"><h2 className="font-heading text-xl font-bold">Registration submitted</h2><p>Your reference number:</p><p className="break-all font-heading text-2xl font-bold text-primary">{completed.reference}</p><p>Save this number. Your registration is pending payment review. It is not yet approved.</p>{!internal&&<a className="mrit-button mrit-button--outline" href="/track-registration">Track Registration</a>}<button type="button" className="mrit-button mrit-button--outline" onClick={()=>router.post(path+'/restart')}>Start another registration</button></div>
        :!c?<div><h2 className="font-heading text-xl font-bold">Registration is unavailable</h2><p className="mt-2">{internal?"Staff-assisted registration is disabled or the published requirements are incomplete. Contact the administrator.":"There is no open individual registration with complete published requirements. Check the congress information for updates."}</p></div>
        :agreed&&ticketKey?<RegistrationForm key={ticketKey} c={c} keyValue={ticketKey} verifiedEmail={verifiedEmail} internal={internal} path={path}/>:<Agreements key={c.revision} c={c} internal={internal} path={path}/>}
    </article></div></section></Layout>;
}
