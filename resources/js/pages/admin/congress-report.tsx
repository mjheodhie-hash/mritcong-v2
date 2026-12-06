import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

type Attendee = { id: number; full_name: string; reference_code: string; institution_name_snapshot: string; status: string; slot_status: string; role: string; kind: string; fee_class: string; amount_due_centavos: number; checked_in_at: string | null; evaluated_at: string | null };
type School = { institution_id: number; institution_name_snapshot: string; approved: number; present: number; not_checked_in: number; individual: number; bulk: number; identified_faculty: number; unknown_role: number };
type Filters = { edition: string; view: string; search: string; status: string; kind: string; attendance: string; institution: string; sort: string; direction: string };
type Props = { edition: string | null; filters: Filters; editions: {id:number;title:string;status:string}[]; institutions: {institution_id:number;institution_name_snapshot:string}[]; rows: {data:(Attendee|School)[];total:number;prev_page_url:string|null;next_page_url:string|null;from:number|null;to:number|null} };
const date = (s:string|null) => s ? new Intl.DateTimeFormat('en-PH',{dateStyle:'medium',timeStyle:'short',timeZone:'Asia/Manila'}).format(new Date(s)) : '—';
const money = (n:number) => new Intl.NumberFormat('en-PH',{style:'currency',currency:'PHP'}).format(n/100);
const label = (s:string) => s.replaceAll('_',' ');
const fields = (values:string[]) => values.map(v=>({value:v,label:label(v)}));

export default function CongressReport({edition,filters,editions,institutions,rows}:Props) {
    const [form,setForm] = useState(filters);
    const set = (key:keyof Filters,value:string) => setForm(old=>({...old,[key]:value,...(key==='edition'?{institution:'all'}:{})}));
    const schools = filters.view==='schools';
    const select = (title:string,key:keyof Filters,options:{value:string;label:string}[]) => <label className="grid gap-1 text-sm">{title}<select className="rounded-md border bg-white p-2" value={form[key]} onChange={e=>set(key,e.target.value)}>{options.map(o=><option key={o.value} value={o.value}>{o.label}</option>)}</select></label>;
    const navigate = (next:Filters) => router.get('/manage/reports',next,{preserveState:false});
    return <><Head title="Reports"/><main className="space-y-5 p-4 md:p-7">
        <header><h1 className="text-2xl font-bold">Congress Reports</h1><p className="text-sm text-muted-foreground">{edition??'No available congress'} · {rows.total} matching {schools?'institution groups':'attendee records'}</p></header>
        <nav className="flex flex-wrap gap-2" aria-label="Report type">{[['attendees','Attendee masterlist'],['schools','Institution summary']].map(([v,t])=><button type="button" key={v} aria-pressed={filters.view===v} className={`rounded-md border px-4 py-2 ${filters.view===v?'bg-primary text-primary-foreground':'bg-white'}`} onClick={()=>navigate({...filters,view:v,sort:'default'})}>{t}</button>)}</nav>
        <section className="space-y-4 rounded-xl border bg-white p-4">
            <form className="space-y-3" onSubmit={e=>{e.preventDefault();navigate(form);}}>
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    {select('Congress edition','edition',editions.length?editions.map(e=>({value:String(e.id),label:e.title+(e.status==='archived'?' (archived)':'')})):[{value:'',label:'No congress'}])}
                    <label className="grid gap-1 text-sm">Search<input className="rounded-md border p-2" maxLength={100} value={form.search} onChange={e=>set('search',e.target.value)} placeholder="Name, school or reference"/></label>
                    {select('Institution','institution',[{value:'all',label:'All institutions'},...(form.edition===filters.edition?Array.from(new Map(institutions.map(i=>[String(i.institution_id),{value:String(i.institution_id),label:i.institution_name_snapshot}])).values()):[])])}
                    {select('Registration type','kind',fields(['all','individual','bulk']))}
                    {select('Registration status','status',fields(['all','pending','approved','on_hold','rejected','cancelled']))}
                    {select('Attendance','attendance',fields(['all','present','not_checked_in']))}
                    {!schools&&select('Sort by','sort',[{value:'default',label:'Record ID'},{value:'name',label:'Participant name'},{value:'institution',label:'Institution'}])}
                    {select('Sort direction','direction',[{value:'asc',label:'Ascending'},{value:'desc',label:'Descending'}])}
                </div>
                <div className="flex flex-wrap items-center gap-3"><button className="rounded-md bg-primary px-4 py-2 text-primary-foreground">Apply filters</button><Link className=" mrit-workspace-action" href="/manage/reports" data={{edition:filters.edition,view:filters.view}}>Reset filters</Link></div>
            </form>
            {schools&&<p className="rounded-md bg-muted p-3 text-sm">Summary counts approved, active attendee slots in the applied filters. Turnout = present ÷ matching approved active slots. Not checked in is not a final absence classification. Faculty counts show identified roles only; count-only declarations are not allocated to individual members. Historical institution name snapshots may form separate rows.</p>}
            <a className="inline-block rounded-md border px-3 py-2 text-sm font-medium text-primary" href={`/manage/reports/csv?${new URLSearchParams(filters)}`}>Download all matching records (CSV)</a>
            <a className="ml-2 inline-block rounded-md border px-3 py-2 text-sm font-medium text-primary" href={`/manage/reports/xlsx?${new URLSearchParams(filters)}`}>Excel (.xlsx)</a>
            <a className="ml-2 inline-block rounded-md border px-3 py-2 text-sm font-medium text-primary" href={`/manage/reports/print?${new URLSearchParams(filters)}`} target="_blank" rel="noopener noreferrer">Print / Save as PDF</a>
            <p className="text-xs text-muted-foreground">Exports use the applied filters, not just the visible page. Excel supports up to 10,000 rows; print/PDF up to 2,000. Use CSV or narrower filters for larger reports.</p>
            <div className="overflow-auto"><table className="w-full text-left text-sm"><thead><tr>{(schools?['Institution','Approved active','Present','Not checked in','Turnout','Individual','Bulk','Identified faculty','Unknown role']:['Reference','Participant','Institution','Type','Status','Slot','Role','Fee class','Slot fee','Attendance','Evaluation']).map(t=><th className="whitespace-nowrap p-2" key={t}>{t}</th>)}</tr></thead><tbody>
                {rows.data.map(r=>{if('id' in r){return <tr key={r.id} className="border-t">{[r.reference_code,r.full_name,r.institution_name_snapshot,label(r.kind),label(r.status),r.slot_status,label(r.role),r.fee_class,money(r.amount_due_centavos),date(r.checked_in_at),date(r.evaluated_at)].map((v,i)=><td className="p-2" key={i}>{v}</td>)}</tr>;} const turnout=Number(r.approved)?100*Number(r.present)/Number(r.approved):0;return <tr key={`${r.institution_id}:${r.institution_name_snapshot}`} className="border-t">{[r.institution_name_snapshot,r.approved,r.present,r.not_checked_in,`${turnout.toFixed(2)}%`,r.individual,r.bulk,r.identified_faculty,r.unknown_role].map((v,i)=><td className="p-2" key={i}>{v}</td>)}</tr>;})}
            </tbody></table>{!rows.data.length&&<p className="p-4 text-sm text-muted-foreground">No matching records.</p>}</div>
            <div className="flex flex-wrap items-center gap-4 text-sm"><span>{rows.from??0}–{rows.to??0} of {rows.total}</span>{rows.prev_page_url&&<Link className=" mrit-workspace-action" href={rows.prev_page_url}>Previous</Link>}{rows.next_page_url&&<Link className=" mrit-workspace-action" href={rows.next_page_url}>Next</Link>}</div>
        </section>
    </main></>;
}
