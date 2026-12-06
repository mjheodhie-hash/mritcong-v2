import { useState } from 'react';
import { Search } from 'lucide-react';
import { visibleRecords, type RecordOptions, type RecordSort } from '@/lib/record-list';
export function useRecordList<T>(rows:readonly T[], options:RecordOptions<T>, allPages=false, filterLabel='Status', disabled=false) {
    const [query,setQuery]=useState(''); const [status,setStatus]=useState(''); const [sort,setSort]=useState<RecordSort>('original');
    const visible=visibleRecords(rows,options,query,status,sort);
    const statuses=options.status?[...new Set([...rows.map(options.status),status])].filter(Boolean).sort():[];
    const field='min-w-0 w-full rounded-lg border border-input bg-card px-3 py-2 text-sm text-foreground';
    const filtered=query.trim()!==''||status!==''||sort!=='original';
    const controls=<div className="my-3 space-y-2 rounded-xl border bg-muted/30 p-3">
      <fieldset disabled={disabled} className="grid min-w-0 items-end gap-2 sm:grid-cols-2 lg:grid-cols-4 disabled:opacity-60">
        <label className="block text-xs font-medium sm:col-span-2">Search {allPages?'records':'this page'}<span className="relative mt-1 block"><Search aria-hidden="true" className="absolute left-3 top-2.5 size-4 text-muted-foreground"/><input type="search" value={query} onChange={e=>setQuery(e.target.value)} className={field+' pl-9'} placeholder="Enter a name or reference"/></span></label>
        {options.status&&<label className="block text-xs font-medium">{filterLabel}<select className={field+' mt-1'} value={status} onChange={e=>setStatus(e.target.value)}><option value="">{filterLabel==='Status'?'All statuses':'All types'}</option>{statuses.map(v=><option key={v} value={v}>{v.replaceAll('_',' ').replace(/^./,c=>c.toUpperCase())}</option>)}</select></label>}
        <label className="block text-xs font-medium">Sort by name<select className={field+' mt-1'} value={sort} onChange={e=>setSort(e.target.value as RecordSort)}><option value="original">Original order</option><option value="asc">A–Z</option><option value="desc">Z–A</option></select></label>
      </fieldset>
      <div className="flex flex-wrap items-center justify-between gap-2"><p role="status" className="text-xs text-muted-foreground">Showing {visible.length} of {rows.length} {allPages?'records':'records on this page'}. {!allPages&&'Use Previous or Next to browse more.'}</p>{disabled&&<p className="text-xs text-muted-foreground">Finish or close the open review before changing filters.</p>}{filtered&&<button disabled={disabled} type="button" className="text-sm font-medium text-primary underline" onClick={()=>{setQuery('');setStatus('');setSort('original');}}>Clear filters</button>}</div>
    </div>;
    return {visible,controls,filtered};
}
