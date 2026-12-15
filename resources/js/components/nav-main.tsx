import { Link, usePage } from '@inertiajs/react';
import { useId, useState } from 'react';
import { ChevronDown } from 'lucide-react';
import { showNavigationItems } from '@/lib/workflow-presentation';
import { SidebarGroup, SidebarGroupLabel, SidebarMenu, SidebarMenuButton, SidebarMenuItem, useSidebar } from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import type { NavItem } from '@/types';
export function NavMain({items,label='Overview'}:{items:NavItem[];label?:string}) {
    const {isCurrentUrl,currentUrl}=useCurrentUrl(); const pageUrl=usePage().url; const {setOpenMobile,state,isMobile}=useSidebar();
    const groupId=useId(); const [expanded,setExpanded]=useState(true);
    const active=(item:NavItem)=>{
        if(typeof item.href==='string') {
            if(label==='Competitions') { const current=new URL(pageUrl,'https://local.invalid'); const target=new URL(item.href,'https://local.invalid'); return current.pathname===target.pathname && (current.searchParams.get('competition')??'')===(target.searchParams.get('competition')??''); }
            if(label==='Congress Management') return currentUrl.split('?')[0]===item.href.split('?')[0]||currentUrl.startsWith(`${item.href}/`)||new URL(pageUrl,'https://workspace.invalid').pathname==='/admin/system-customization';
        }
        return isCurrentUrl(item.href)||(typeof item.href==='string'&&currentUrl.startsWith(`${item.href}/`))||(label==='Account'&&currentUrl.startsWith('/settings/'));
    };
    const hasActive=items.some(active);
    const shown=showNavigationItems(state==='collapsed',isMobile,expanded,hasActive);
    return <SidebarGroup className="px-2 py-0">
        <SidebarGroupLabel asChild><button type="button" className="mrit-nav-section w-full justify-between" tabIndex={state==='collapsed'&&!isMobile?-1:undefined} aria-expanded={shown} aria-controls={groupId} onClick={()=>setExpanded(v=>!v)} disabled={hasActive || (state==='collapsed'&&!isMobile)} title={hasActive?'Current section stays open':undefined}><span>{label}</span><ChevronDown aria-hidden="true" className={shown?'rotate-0':'-rotate-90'}/></button></SidebarGroupLabel>
        <SidebarMenu id={groupId} hidden={!shown} className={!shown?'!hidden':undefined}>{items.map(item=><SidebarMenuItem key={typeof item.href==='string'?item.href:item.title}><SidebarMenuButton asChild isActive={active(item)} tooltip={{children:item.title}}><Link href={item.href} aria-current={active(item)?'page':undefined} onClick={()=>setOpenMobile(false)}>{item.icon&&<item.icon/>}<span>{item.title}</span></Link></SidebarMenuButton></SidebarMenuItem>)}</SidebarMenu>
    </SidebarGroup>;
}
