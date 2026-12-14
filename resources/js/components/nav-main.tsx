import { Link, usePage } from '@inertiajs/react';
import { SidebarGroup, SidebarMenu, SidebarMenuButton, SidebarMenuItem, useSidebar } from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import type { NavItem } from '@/types';
export function NavMain({items,label='Overview'}:{items:NavItem[];label?:string}) {
    const {isCurrentUrl,currentUrl}=useCurrentUrl(); const pageUrl=usePage().url; const {setOpenMobile}=useSidebar();
    const active=(item:NavItem)=>{
        if(typeof item.href==='string') {
            if(label==='Competitions') { const current=new URL(pageUrl,'https://local.invalid'); const target=new URL(item.href,'https://local.invalid'); return current.pathname===target.pathname && (current.searchParams.get('competition')??'')===(target.searchParams.get('competition')??''); }
            if(label==='Congress Management') return currentUrl.split('?')[0]===item.href.split('?')[0]||currentUrl.startsWith(`${item.href}/`)||new URL(pageUrl,'https://workspace.invalid').pathname==='/admin/system-customization';
        }
        return isCurrentUrl(item.href)||(typeof item.href==='string'&&currentUrl.startsWith(`${item.href}/`))||(label==='Account'&&currentUrl.startsWith('/settings/'));
    };
    return <SidebarGroup className="px-2 py-0">

        <SidebarMenu>{items.map(item=><SidebarMenuItem key={typeof item.href==='string'?item.href:item.title}><SidebarMenuButton asChild isActive={active(item)} tooltip={{children:item.title}}><Link href={item.href} aria-current={active(item)?'page':undefined} onClick={()=>setOpenMobile(false)}>{item.icon&&<item.icon/>}<span>{item.title}</span></Link></SidebarMenuButton></SidebarMenuItem>)}</SidebarMenu>
    </SidebarGroup>;
}
