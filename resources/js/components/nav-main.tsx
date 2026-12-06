import { Link } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import { useState } from 'react';
import { SidebarGroup, SidebarGroupLabel, SidebarMenu, SidebarMenuButton, SidebarMenuItem, useSidebar } from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import type { NavItem } from '@/types';
export function NavMain({items,label='Overview'}:{items:NavItem[];label?:string}) {
    const {isCurrentUrl,currentUrl}=useCurrentUrl(); const {setOpenMobile,state}=useSidebar();
    const active=(item:NavItem)=>isCurrentUrl(item.href)||(typeof item.href==='string'&&currentUrl.startsWith(`${item.href}/`))||(label==='Account'&&currentUrl.startsWith('/settings/'));
    const [closed,setClosed]=useState(false);
    const hasActive=items.some(active); const collapsible=items.length>1;
    const open=!collapsible||!closed||hasActive||state==='collapsed';
    return <SidebarGroup className="px-2 py-0">
        {collapsible?<SidebarGroupLabel asChild><button type="button" className="w-full justify-between" aria-expanded={open} disabled={hasActive} onClick={()=>setClosed(v=>!v)}>{label}<ChevronDown aria-hidden="true" className={`transition-transform ${open?'':'-rotate-90'}`}/></button></SidebarGroupLabel>:<SidebarGroupLabel>{label}</SidebarGroupLabel>}
        {open&&<SidebarMenu>{items.map(item=><SidebarMenuItem key={item.title}><SidebarMenuButton asChild isActive={active(item)} tooltip={{children:item.title}}><Link href={item.href} aria-current={active(item)?'page':undefined} onClick={()=>setOpenMobile(false)}>{item.icon&&<item.icon/>}<span>{item.title}</span></Link></SidebarMenuButton></SidebarMenuItem>)}</SidebarMenu>}
    </SidebarGroup>;
}
