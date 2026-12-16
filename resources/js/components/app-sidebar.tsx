import { Link, usePage } from '@inertiajs/react';
import { CalendarDays, ClipboardList, FileText, Globe, LayoutGrid, Mail, Settings, UsersRound, X, ScanLine, Award, ChartNoAxesCombined, Trophy, History } from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem, useSidebar } from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { edit as profileEdit } from '@/routes/profile';
import { congressDates } from '@/types/workspace';
import type { NavItem } from '@/types';

function SidebarContents() {
    const { props: { workspace } } = usePage();
    const { setOpenMobile } = useSidebar();
    const admin = workspace?.role === 'system_administrator';
    const close = () => setOpenMobile(false);
    const congress = workspace?.currentCongress;
    const account: NavItem[] = [{ title: 'Account Settings', href: profileEdit(), icon: Settings }];
    return <>
        <SidebarHeader className="gap-3 border-b border-sidebar-border p-3 group-data-[collapsible=icon]:p-2">
            <button type="button" className="ml-auto grid size-8 place-items-center rounded-md hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring md:hidden" onClick={close} aria-label="Close navigation"><X size={20} aria-hidden="true" /></button>
            <SidebarMenu><SidebarMenuItem><SidebarMenuButton size="lg" asChild tooltip="MRITCONG"><Link href={workspace ? dashboard() : '/'} aria-label="MRITCONG" onClick={close}><AppLogo /></Link></SidebarMenuButton></SidebarMenuItem></SidebarMenu>
            {workspace && <div className="rounded-xl bg-accent px-3 py-3 group-data-[collapsible=icon]:hidden">

                <p className="mt-1 break-words font-heading text-sm font-bold text-brand-deep">{congress?.title ?? 'No active congress'}</p>
                {congress && <p className="mt-1 text-xs text-muted-foreground">{congressDates(congress)}</p>}
            </div>}
        </SidebarHeader>
        <SidebarContent className="gap-3 py-3">
            {workspace && <NavMain label="Overview" items={[{ title: 'Dashboard', href: dashboard(), icon: LayoutGrid }]} />}
            {(admin || workspace?.role === 'registration_committee') && <>
                <NavMain label="Registration" items={[{title:'Registrations / Payments',href:'/manage/registrations',icon:ClipboardList},{title:'Attendee Registry',href:'/manage/attendee-status',icon:UsersRound}]} />
                {!admin && workspace?.congressDay && <NavMain label="Congress day" items={[{title:'Attendance & QR Scanner',href:'/manage/attendance',icon:ScanLine}]} />}
                {!admin&&<NavMain label="After the congress" items={[{title:'Evaluation support',href:'/manage/evaluation',icon:FileText},{title:'Certificate support',href:'/manage/certificates',icon:Award},{title:'Reports',href:'/manage/reports',icon:ChartNoAxesCombined}]} />}
            </>}
            {workspace?.role === "competition_committee" && <NavMain label="Competitions" items={[{title:"All competitions",href:"/manage/competitions",icon:Trophy},...workspace.competitions.map(c=>({title:c.title,href:`/manage/competitions?competition=${c.id}`,icon:Trophy}))]} />}
            {admin && <>
                <NavMain label="Congress Management" items={[{ title: 'Congress Editions', href: '/admin/congress-editions', icon: CalendarDays }]}  />
                <NavMain label="System Settings" items={[{title:"Privacy Policies",href:"/admin/registration-privacy",icon:FileText},{title:"Audit Logs",href:"/admin/audit-logs",icon:History},{title:"Reports",href:"/manage/reports",icon:ChartNoAxesCombined}]} />
                <NavMain label="Personnel" items={[{ title: 'Personnel Management', href: '/admin/personnel', icon: UsersRound }, { title: 'Committee Invitations', href: '/admin/committee-invitations', icon: Mail }]} />
            </>}
            {workspace && !admin && <NavMain label="Activity" items={[{title:"Audit Logs",href:"/manage/audit-logs",icon:History}]} />}
            <NavMain label="Account" items={account} />
        </SidebarContent>
        <SidebarFooter className="border-t border-sidebar-border">
            <SidebarMenu><SidebarMenuItem><SidebarMenuButton asChild tooltip="Public Website"><Link href="/" onClick={close}><Globe /><span>Public Website</span></Link></SidebarMenuButton></SidebarMenuItem></SidebarMenu>
            <NavUser />
        </SidebarFooter>
    </>;
}
export function AppSidebar() {
    return <Sidebar collapsible="icon" variant="sidebar"><SidebarContents /></Sidebar>;
}
