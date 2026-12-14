import { useEffect, useRef } from 'react';
import { router } from '@inertiajs/react';
type Filters=Record<string,string|string[]>;
function signature(filters:Filters) {
 return JSON.stringify(Object.fromEntries(Object.entries(filters).sort(([a],[b])=>a.localeCompare(b)).map(([key,value])=>[key,typeof value==='string'?value.trim():value])));
}
/** Debounce read-only navigation and keep the filter controls mounted during the request. */
export function useLiveFilters(path:string,draft:Filters,applied:Filters,enabled=true) {
 const desired=signature(draft),current=signature(applied);
 const currentRef=useRef(current); currentRef.current=current;
 const last=useRef<string|null>(null);
 useEffect(()=>{
  if(!enabled||desired===currentRef.current){last.current=null;return;}
  if(last.current===desired)return;
  let cancel:(()=>void)|undefined;
  const timer=window.setTimeout(()=>{
   last.current=desired;
   router.get(path,JSON.parse(desired),{preserveState:true,preserveScroll:true,replace:true,onCancelToken:token=>{cancel=()=>token.cancel();},onCancel:()=>{if(last.current===desired)last.current=null;}});
  },350);
  return()=>{window.clearTimeout(timer);cancel?.();};
 },[path,desired,enabled]);
}
