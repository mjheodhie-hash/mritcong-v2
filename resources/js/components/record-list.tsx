import { useLiveFilters } from '@/hooks/use-live-filters';
import ChoiceField from '@/components/choice-field';
import { useState } from 'react';
import { Search } from 'lucide-react';
import { visibleRecords, type RecordOptions, type RecordSort } from '@/lib/record-list';
export function useRecordList<T>(rows:readonly T[], options:RecordOptions<T>, allPages=false, filterLabel='Status', disabled=false) {
    const [query,setQuery]=useState(''); const [status,setStatus]=useState(''); const [sort,setSort]=useState<RecordSort>('original');
    const visible=visibleRecords(rows,options,query,status,sort);
    const statuses=options.status?[...new Set([...rows.map(options.status),status])].filter(Boolean).sort():[];
    const field='min-w-0 w-full rounded-lg border border-input bg-card px-3 py-2 text-sm text-foreground';
    const filtered=query.trim()!==''||status!==''||sort!=='original';
    const controls=<div className="mrit-record-filters my-3 space-y-2 rounded-xl border bg-muted/30 p-3">
      <fieldset disabled={disabled} className="grid min-w-0 items-end gap-2 sm:grid-cols-[minmax(0,1fr)_auto] disabled:opacity-60">
        <label className="block text-xs font-medium">Search {allPages?'records':'this page'}<span className="relative mt-1 block"><Search aria-hidden="true" className="absolute left-3 top-2.5 size-4 text-muted-foreground"/><input type="search" value={query} onChange={e=>setQuery(e.target.value)} className={field+' pl-9'} placeholder="Enter a name or reference"/></span></label>
        <details className="mrit-filter-details"><summary>Filters &amp; sort{status||sort!=='original'?' (active)':''}</summary><div className="mrit-filter-fields">{options.status&&<ChoiceField compact label={filterLabel} value={status} options={[["",filterLabel==='Status'?'All statuses':'All types'],...statuses.map(v=>[v,v.replaceAll('_',' ').replace(/^./,c=>c.toUpperCase())] as const)]} onChange={setStatus}/>}
        <ChoiceField compact label="Sort by name" value={sort} options={[["original","Original"],["asc","A–Z"],["desc","Z–A"]]} onChange={v=>setSort(v as RecordSort)}/></div></details>
      </fieldset>
      <div className="flex flex-wrap items-center justify-between gap-2"><p role="status" className="text-xs text-muted-foreground">Showing {visible.length} of {rows.length} {allPages?'records':'records on this page'}. {!allPages&&'Use Previous or Next to browse more.'}</p>{disabled&&<p className="text-xs text-muted-foreground">Finish or close the open review before changing filters.</p>}{filtered&&<button disabled={disabled} type="button" className="mrit-workspace-action text-primary" onClick={()=>{setQuery('');setStatus('');setSort('original');}}>Reset filters</button>}</div>
    </div>;
    return {visible,controls,filtered};
}


export type ListFilters={list_search:string;list_status:string;list_sort:string};
import { usePage } from '@inertiajs/react';
function ServerControls({filters,statuses,total,extra,filterLabel,disabled}:{filters:ListFilters;statuses:string[];total:number;extra:Record<string,string>;filterLabel:string;disabled:boolean}){
 const [draft,setDraft]=useState(filters);
 const path=usePage().url.split('?')[0];
 useLiveFilters(path,{...extra,...draft},{...extra,...filters},!disabled);
 const busy=!disabled && Object.keys(draft).some(k=>draft[k as keyof ListFilters].trim()!==filters[k as keyof ListFilters].trim());
 const cls='mt-1 w-full rounded-lg border border-input bg-card px-3 py-2 text-sm text-foreground';
 return <form aria-busy={busy} className="mrit-record-filters my-3 space-y-2 rounded-xl border bg-muted/30 p-3" onSubmit={e=>e.preventDefault()}><fieldset disabled={disabled} className="grid min-w-0 items-end gap-2 sm:grid-cols-[minmax(0,1fr)_auto]">
 <label className="text-xs font-medium">Search all records<input type="search" maxLength={150} className={cls} placeholder="e.g. Name or reference" value={draft.list_search} onChange={e=>setDraft(d=>({...d,list_search:e.target.value}))}/></label>
 <details className="mrit-filter-details"><summary>Filters &amp; sort{draft.list_status||draft.list_sort!=='original'?' (active)':''}</summary><div className="mrit-filter-fields"><div><ChoiceField compact label={filterLabel} value={draft.list_status} options={[["","All"],...statuses.map(s=>[s,s.replaceAll('_',' ').replace(/^./,c=>c.toUpperCase())] as const)]} onChange={v=>setDraft(d=>({...d,list_status:v}))}/></div>
 <div><ChoiceField compact label="Sort by name" value={draft.list_sort} options={[["original","Original"],["asc","A–Z"],["desc","Z–A"]]} onChange={v=>setDraft(d=>({...d,list_sort:v}))}/></div></div></details></fieldset>
 <div className="flex flex-wrap items-center gap-2"><button disabled={disabled} type="button" className="mrit-workspace-action" hidden={!draft.list_search&&!draft.list_status&&draft.list_sort==='original'} onClick={()=>{const next={list_search:'',list_status:'',list_sort:'original'};setDraft(next);}}>Reset filters</button><p role="status" className="text-xs text-muted-foreground">{busy ? `${total} matching records for applied filters. Updating results…` : `${total} matching records across all pages.`}</p></div></form>;
}
export function serverRecordList<T>(page:{data:T[];total:number}|null,filters:ListFilters,statuses:string[],extra:Record<string,string>={},filterLabel='Status',disabled=false){
 return {visible:page?.data??[],controls:<ServerControls key={JSON.stringify(extra)} filters={filters} statuses={statuses} total={page?.total??0} extra={extra} filterLabel={filterLabel} disabled={disabled}/>};
}
