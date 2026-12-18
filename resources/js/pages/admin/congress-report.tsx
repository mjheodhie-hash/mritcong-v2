import { FileText } from 'lucide-react';
import { useLiveFilters } from '@/hooks/use-live-filters';
import ChoiceField from '@/components/choice-field';
import TaskDialog from '@/components/task-dialog';
import { Head, Link, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

type Attendee = { selection_key:string; id: number; full_name: string; reference_code: string; attendee_code: string | null; institution_name_snapshot: string; status: string; slot_status: string; role: string; education_level:string|null; program:string|null;year_level:string|null;institution_address_snapshot:string|null; kind: string; fee_class: string; amount_due_centavos: number; checked_in_at: string | null; evaluated_at: string | null; certificate_issued_at: string | null };
type Submission = {selection_key:string; reference_code:string; institution_name_snapshot:string; kind:string;status:string; participant_count:number;paid_slots:number;free_slots:number;amount_due_centavos:number;submitted_at:string};
type School = { selection_key:string; institution_id: number; institution_name_snapshot: string; approved: number; present: number; not_checked_in: number; individual: number; bulk: number; identified_faculty: number; unknown_role: number };
type Filters = { edition: string; view: string; search: string; status: string; kind: string; attendance: string; institution: string; sort: string; direction: string; role:string;education:string;year:string;program:string;per_page:string; evaluation:string;certificate:string;fee_class:string;fee:string;analytics:string };
type Props = { academicOptions:{education:{value:string;label:string}[];year:{value:string;label:string}[]}; exportColumns:string[]; edition: string | null; filters: Filters; editions: {id:number;title:string;status:string}[]; institutions: {institution_id:number;institution_name_snapshot:string}[]; rows: {data:(Attendee|School|Submission)[];total:number;prev_page_url:string|null;next_page_url:string|null;from:number|null;to:number|null} };
const date = (s:string|null) => s ? new Intl.DateTimeFormat('en-PH',{dateStyle:'medium',timeStyle:'short',timeZone:'Asia/Manila'}).format(new Date(s)) : '—';
const money = (n:number) => new Intl.NumberFormat('en-PH',{style:'currency',currency:'PHP'}).format(n/100);
const label = (s:string) => s.replaceAll('_',' ');
const fields = (values:string[]) => values.map(v=>({value:v,label:label(v)}));

export default function CongressReport({edition,filters,editions,institutions,rows,exportColumns,academicOptions}:Props) {
    const [form,setForm] = useState(filters);
    const [filterOpen,setFilterOpen] = useState(false);
    const pending=Object.keys(form).some(key=>form[key as keyof Filters].trim()!==filters[key as keyof Filters].trim());
    useLiveFilters('/manage/reports',form,filters,!form.fee||/^[0-9]{1,7}([.][0-9]{1,2})?$/.test(form.fee));
    const [scope,setScope] = useState<'all'|'page'|'selected'>('all');
    const [selected,setSelected] = useState<string[]>([]);
    const signature=JSON.stringify(filters)+JSON.stringify(rows.data.map(r=>r.selection_key));
    useEffect(()=>{setScope('all');setSelected([]);},[signature]);
    const pageKeys = rows.data.map(r=>r.selection_key);
    const visibleSelected = selected.filter(key=>pageKeys.includes(key));
    const [exportChoice,setExportChoice]=useState<string[]|null>(null);
    const [exportColumnsOpen,setExportColumnsOpen]=useState(false);
    const chosenColumns=exportChoice===null?exportColumns:exportChoice.filter(c=>exportColumns.includes(c));
    const exportCount = pending||!chosenColumns.length?0:scope==='all'?rows.total:scope==='page'?pageKeys.length:visibleSelected.length;
    const choose = (key:string,checked:boolean) => {setScope('selected');setSelected(old=>{const base=scope==='all'||scope==='page'?pageKeys:old;return checked?[...new Set([...base,key])]:base.filter(k=>k!==key);});};
    const exportUrl = (format:string) => {
        const params = new URLSearchParams({...filters,scope});
        if(exportChoice!==null)chosenColumns.forEach(c=>params.append('columns[]',c));
        if(scope!=='all') (scope==='page'?pageKeys:visibleSelected).forEach(key=>params.append('selected[]',key));
        return `/manage/reports/${format}?${params}`;
    };
    const exportTooLong=exportUrl('xlsx').length>7000;
    const set = (key:keyof Filters,value:string) => setForm(old=>({...old,[key]:value,...(key==='edition'?{institution:'all',analytics:'',education:'all',year:'all'}:{})}));
    const schools = filters.view==='schools';
    const submissions = filters.view==='submissions';
    const headers=submissions?['Reference','Institution','Type','Status','Roster size','Paid slots','Free slots','Amount due','Submitted']:schools?['Institution','Approved active','Present','Not checked in','Turnout','Individual','Bulk','Identified faculty','Unknown role']:['Reference','Attendee ID','Participant','Institution','Type','Status','Slot','Role','Fee class','Slot fee','Attendance','Evaluation','Education','Program / Strand','Year level','Institution address','Certificate issued'];
    const [columnOpen,setColumnOpen]=useState(false);
    const [columnChoice,setColumnChoice]=useState<Record<string,boolean>>({});
    const shown=(name:string)=>columnChoice[name]??(schools||submissions||['Attendee ID','Participant','Institution','Type','Status','Slot fee','Attendance','Evaluation','Certificate issued'].includes(name));
    const [detail,setDetail]=useState<{title:string;values:(string|number)[]}|null>(null);

    const select = (title:string,key:keyof Filters,options:{value:string;label:string}[]) => <ChoiceField compact label={title} value={form[key]} options={options.map(o=>[o.value,o.label] as const)} onChange={v=>set(key,v)}/>;
    const academic = (key:'education'|'year') => {
        const items = [{value:'all',label:'All'},...(form.edition===filters.edition?academicOptions[key]:[])];
        if(!items.some(o=>o.value===form[key])) items.push({value:form[key],label:form[key].startsWith('value:')?form[key].slice(6):form[key]});
        return items;
    };
    const navigate = (next:Filters) => router.get('/manage/reports',next,{preserveState:false});
    return <><Head title="Reports"/><main className="space-y-5 p-4 md:p-7">
        <header><h1 className="text-2xl font-bold">Congress Reports</h1><p className="text-sm text-muted-foreground">{edition??'No available congress'} · {rows.total} matching {schools?'institution groups':submissions?'registration references':filters.view==='registrants'?'registration participant records':'approved attendees'}</p></header>
        <nav className="mrit-view-tabs" aria-label="Report type">{[['attendees','Approved attendees'],['submissions','Registration references'],['registrants','Participant records'],['schools','Institution summary']].map(([v,t])=><button type="button" key={v} aria-pressed={filters.view===v} className={`rounded-md border px-4 py-2 ${filters.view===v?'bg-primary text-primary-foreground':'bg-card'}`} onClick={()=>navigate({...filters,view:v,sort:'default',status:'all',attendance:'all',evaluation:'all',certificate:'all',role:'all',education:'all',year:'all',program:'',fee_class:'all',fee:'',analytics:'',search:''})}>{t}</button>)}</nav>
        <section className="space-y-4 rounded-xl border bg-card p-4">
            <div className="flex flex-wrap items-center gap-2"><button type="button" className="mrit-workspace-action" aria-expanded={filterOpen} aria-controls="report-filter-fields" onClick={()=>setFilterOpen(v=>!v)}>{filterOpen?'Hide filters':'Filter and sort'}</button><Link className="mrit-workspace-action" href="/manage/reports" data={{edition:filters.edition,view:filters.view}}>Reset filters</Link></div>
            <div className="flex flex-wrap gap-1.5" aria-label="Applied filters">{Object.entries(filters).filter(([k,v])=>!['edition','view','per_page','sort','direction','analytics'].includes(k)&&v&&v!=='all').map(([k,v])=><span key={k} className="rounded-md border px-2 py-1 text-xs">{label(k)}: {k==='institution'?(institutions.find(i=>String(i.institution_id)===v)?.institution_name_snapshot??v):k==='education'||k==='year'?(academicOptions[k].find(o=>o.value===v)?.label??v):label(v)}</span>)}</div>
            {filters.analytics&&<div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border bg-muted p-3 text-sm"><span>Showing attendees matching the dashboard filters. Further filters narrow this selection.</span><button type="button" className="mrit-workspace-action" onClick={()=>set('analytics','')}>Clear dashboard filters</button></div>}
            {filterOpen&&<form id="report-filter-fields" className="space-y-3 rounded-lg border p-3" onSubmit={e=>e.preventDefault()}>
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    {select('Congress edition','edition',editions.length?editions.map(e=>({value:String(e.id),label:e.title+(e.status==='archived'?' (archived)':'')})):[{value:'',label:'No congress'}])}
                    <label className="grid gap-1 text-sm">Search<input className="rounded-md border p-2" maxLength={100} value={form.search} onChange={e=>set('search',e.target.value)} placeholder={submissions?"School or reference":"Name, school or reference"}/></label>
                    {select('Institution','institution',[{value:'all',label:'All institutions'},...(form.edition===filters.edition?Array.from(new Map(institutions.map(i=>[String(i.institution_id),{value:String(i.institution_id),label:i.institution_name_snapshot}])).values()):[])])}
                    {select('Registration type','kind',fields(['all','individual','bulk']))}
                    {(form.view==='registrants'||submissions)&&select('Registration status','status',fields(['all','pending','approved','on_hold','rejected','cancelled']))}
                    {!submissions&&<>{select('Role','role',fields(['all','student','faculty','professional','other','unknown']))}
                    {select('Education level','education',academic('education'))}
                    {select('Year level','year',academic('year'))}
                    <label className="grid gap-1 text-sm">Program / Strand<input className="rounded-md border p-2" maxLength={100} value={form.program} onChange={e=>set('program',e.target.value)} placeholder="e.g. BS Information Technology"/></label>
                    {select('Attendance','attendance',fields(['all','present','not_checked_in']))}
                    {select('Evaluation','evaluation',fields(['all','completed','not_completed']))}
                    {select('Certificate','certificate',fields(['all','issued','not_issued']))}
                    {select('Fee class','fee_class',fields(['all','paid','free']))}
                    <label className="grid gap-1 text-sm">Exact slot fee (PHP)<input className="rounded-md border bg-card p-2" inputMode="decimal" maxLength={10} pattern="[0-9]{1,7}([.][0-9]{1,2})?" value={form.fee} onChange={e=>set('fee',e.target.value)} placeholder="e.g. 450.00"/></label>
                    </>}
                    {select('Rows per page','per_page',fields(['10','25','50']))}
                    {submissions&&select('Sort by','sort',[{value:'default',label:'Record ID'},{value:'reference',label:'Reference'},{value:'institution',label:'Institution'},{value:'status',label:'Status'},{value:'submitted',label:'Submitted'},{value:'fee',label:'Amount due'}])}
                    {!schools&&!submissions&&select('Sort by','sort',[{value:'default',label:'Record ID'},{value:'name',label:'Participant name'},{value:'institution',label:'Institution'},{value:'role',label:'Role'},{value:'year',label:'Year level'},{value:'program',label:'Program'},{value:'status',label:'Registration status'},{value:'fee',label:'Slot fee'},{value:'attendance',label:'Attendance date'},{value:'evaluation',label:'Evaluation date'},{value:'certificate',label:'Certificate date'}])}
                    {select('Sort direction','direction',[{value:'asc',label:'Ascending'},{value:'desc',label:'Descending'}])}
                </div>
                <div className="flex flex-wrap items-center gap-3"><span role="status" className="text-xs text-muted-foreground">{pending?'Updating results…':'Results up to date'}</span></div>
            </form>}
            {submissions&&<p className="rounded-md bg-muted p-3 text-sm">One row per registration reference. Each bulk roster counts once, even if it has many participants.</p>}
            {schools&&<p className="rounded-md bg-muted p-3 text-sm">Summary counts approved, active attendee slots in the applied filters. Turnout = present ÷ matching approved active slots. Not checked in is not a final absence classification. Faculty counts show identified roles only; count-only declarations are not allocated to individual members. Institutions may appear separately if recorded under different names.</p>}
            <section className="space-y-3 rounded-lg border p-3" aria-label="Export selection">
                <div className="flex flex-wrap items-center justify-between gap-2"><strong>Export records</strong><span role="status" className="text-sm font-medium">{pending?'Updating…':scope==='all'?'All matching records selected':`${exportCount} selected`}</span></div>
                <div className="flex flex-wrap gap-2">
                    <button disabled={pending} type="button" aria-pressed={scope==='all'} className="rounded-md border px-3 py-2 text-sm aria-pressed:bg-primary aria-pressed:text-primary-foreground" onClick={()=>{setScope('all');setSelected([]);}}>Select all matching</button>
                    <button type="button" aria-pressed={scope==='page'} disabled={pending||!pageKeys.length} className="rounded-md border px-3 py-2 text-sm aria-pressed:bg-primary aria-pressed:text-primary-foreground disabled:opacity-50" onClick={()=>{setScope('page');setSelected(pageKeys);}}>Select current page</button>
                    <button type="button" className="rounded-md border px-3 py-2 text-sm" onClick={()=>{setScope('selected');setSelected([]);}}>Deselect all</button>
                </div>
                <p className="text-xs text-muted-foreground">{scope==='all'?'All records matching the applied filters, including other pages.':scope==='page'?'Only the records displayed on this page.':'Only checked records on this page.'} Filters and page changes reset selection.</p>
                <div className="flex flex-wrap items-center gap-2"><button type="button" className="mrit-workspace-action" onClick={()=>setExportColumnsOpen(true)}>Export columns ({chosenColumns.length})</button>{submissions&&<button type="button" className="mrit-workspace-action" onClick={()=>setExportChoice(['Reference'])}>Reference numbers only</button>}{exportChoice!==null&&<button type="button" className="mrit-workspace-action" onClick={()=>setExportChoice(null)}>All export columns</button>}</div>
                <TaskDialog title="Export columns" description="These columns apply to CSV, Excel and print. Row filters and selection are unchanged." open={exportColumnsOpen} onOpenChange={setExportColumnsOpen}><div className="grid gap-3 sm:grid-cols-2">{exportColumns.map(c=><label key={c} className="flex items-center gap-2 text-sm"><input type="checkbox" checked={chosenColumns.includes(c)} onChange={e=>setExportChoice(e.target.checked?[...chosenColumns,c]:chosenColumns.filter(k=>k!==c))}/>{c}</label>)}</div><div className="flex flex-wrap gap-2"><button type="button" className="mrit-workspace-action" onClick={()=>setExportChoice(null)}>Select all</button><button type="button" className="mrit-workspace-action" onClick={()=>setExportChoice([])}>Deselect all</button><button type="button" className="mrit-workspace-action" onClick={()=>setExportColumnsOpen(false)}>Done</button></div>{!chosenColumns.length&&<p role="status" className="text-sm text-muted-foreground">Select at least one column to export.</p>}</TaskDialog>
                <div className="flex flex-wrap gap-2">{[['csv','Download CSV'],['xlsx','Excel (.xlsx)'],['print','Print / Save as PDF']].map(([format,title])=>exportCount>0&&!exportTooLong?<a key={format} className="inline-block rounded-md border px-3 py-2 text-sm font-medium text-primary" href={exportUrl(format)} target={format==='print'?'_blank':undefined} rel={format==='print'?'noopener noreferrer':undefined}>{title}</a>:<button key={format} type="button" disabled className="rounded-md border px-3 py-2 text-sm opacity-50">{title}</button>)}</div>
                {exportTooLong&&<p role="status" className="text-sm text-muted-foreground">Narrow the dashboard filters or select fewer rows or columns to export.</p>}<p className="text-xs text-muted-foreground">Excel: up to 10,000 rows. PDF: up to 2,000.</p>
            </section>
            <div className="flex items-center justify-between gap-2"><button className="mrit-workspace-action" type="button" onClick={()=>setColumnOpen(true)}>Columns</button><span className="text-xs text-muted-foreground">Scroll across for more columns.</span></div>
            <TaskDialog title="Report columns" description="Choose visible table columns. Use Export columns to change downloads and printing." open={columnOpen} onOpenChange={setColumnOpen}><div className="grid gap-3 sm:grid-cols-2">{headers.map(h=><label key={h} className="flex items-center gap-2 text-sm"><input type="checkbox" checked={shown(h)} onChange={e=>setColumnChoice(old=>({...old,[h]:e.target.checked}))}/>{h}</label>)}</div><div className="flex gap-2"><button type="button" className="mrit-workspace-action" onClick={()=>setColumnChoice(Object.fromEntries(headers.map(h=>[h,true])))}>Show all</button><button type="button" className="mrit-workspace-action" onClick={()=>setColumnChoice({})}>Reset</button><button type="button" className="rounded-md bg-primary px-3 py-2 text-primary-foreground" onClick={()=>setColumnOpen(false)}>Done</button></div></TaskDialog>
            {detail&&<TaskDialog title={detail.title} description="Complete record" open onOpenChange={v=>{if(!v)setDetail(null)}}><dl className="grid gap-3 sm:grid-cols-2">{headers.map((h,i)=><div key={h} className="min-w-0 rounded-xl border bg-card p-3 transition-colors hover:border-primary/50"><dt className="flex items-center gap-2 text-xs font-medium text-muted-foreground"><FileText size={14} aria-hidden="true"/>{h}</dt><dd className="mt-2 break-words text-sm font-medium">{detail.values[i]}</dd></div>)}</dl></TaskDialog>}
            <div role="region" aria-label="Report results" tabIndex={0} className="mrit-report-grid rounded-lg border"><table className="w-full text-left text-sm"><thead><tr><th className="p-2" scope="col">Select</th><th scope="col">Details</th>{headers.filter(shown).map(t=><th scope="col" className="whitespace-nowrap p-2" key={t}>{t}</th>)}</tr></thead><tbody>
                {rows.data.map(r=>{if('participant_count' in r){const values=[r.reference_code,r.institution_name_snapshot,label(r.kind),label(r.status),r.participant_count,r.paid_slots,r.free_slots,money(r.amount_due_centavos),date(r.submitted_at)];return <tr key={r.selection_key} className="border-t"><td className="p-2"><input type="checkbox" disabled={pending} aria-label={`Select ${r.reference_code}`} checked={scope!=='selected'||visibleSelected.includes(r.selection_key)} onChange={e=>choose(r.selection_key,e.target.checked)}/></td><td><button type="button" className="mrit-workspace-action" onClick={()=>setDetail({title:r.reference_code,values})}>View</button></td>{values.map((v,i)=>shown(headers[i])?<td className="p-2" key={i}>{v}</td>:null)}</tr>;}if('id' in r){const values=[r.reference_code,r.attendee_code??'Not issued',r.full_name,r.institution_name_snapshot,label(r.kind),label(r.status),r.slot_status,label(r.role),r.fee_class,money(r.amount_due_centavos),date(r.checked_in_at),date(r.evaluated_at),r.education_level??'Not recorded',r.program??'Not recorded',r.year_level??'Not recorded',r.institution_address_snapshot??'Not recorded',date(r.certificate_issued_at)];return <tr key={r.id} className="border-t"><td className="p-2"><input type="checkbox" disabled={pending} aria-label={`Select ${r.full_name}`} checked={scope!=='selected'||visibleSelected.includes(r.selection_key)} onChange={e=>choose(r.selection_key,e.target.checked)}/></td><td><button className="mrit-workspace-action" type="button" onClick={()=>setDetail({title:r.full_name,values})}>View</button></td>{values.map((v,i)=>shown(headers[i])?<td className="p-2" key={i}>{['Institution','Institution address','Participant','Program / Strand'].includes(headers[i])?<span className="mrit-wrap-cell">{v}</span>:v}</td>:null)}</tr>;} const turnout=Number(r.approved)?100*Number(r.present)/Number(r.approved):0;const values=[r.institution_name_snapshot,r.approved,r.present,r.not_checked_in,`${turnout.toFixed(2)}%`,r.individual,r.bulk,r.identified_faculty,r.unknown_role];return <tr key={r.selection_key} className="border-t"><td className="p-2"><input type="checkbox" disabled={pending} aria-label={`Select ${r.institution_name_snapshot}`} checked={scope!=='selected'||visibleSelected.includes(r.selection_key)} onChange={e=>choose(r.selection_key,e.target.checked)}/></td><td><button className="mrit-workspace-action" type="button" onClick={()=>setDetail({title:r.institution_name_snapshot,values})}>View</button></td>{values.map((v,i)=>shown(headers[i])?<td className="p-2" key={i}>{['Institution','Institution address','Participant','Program / Strand'].includes(headers[i])?<span className="mrit-wrap-cell">{v}</span>:v}</td>:null)}</tr>;})}
            </tbody></table>{!rows.data.length&&<p className="p-4 text-sm text-muted-foreground">No matching records.</p>}</div>
            <div className="flex flex-wrap items-center gap-4 text-sm"><span>{rows.from??0}–{rows.to??0} of {rows.total}</span>{rows.prev_page_url&&<Link className=" mrit-workspace-action" href={rows.prev_page_url} preserveState={false}>Previous</Link>}{rows.next_page_url&&<Link className=" mrit-workspace-action" href={rows.next_page_url} preserveState={false}>Next</Link>}</div>
        </section>
    </main></>;
}
