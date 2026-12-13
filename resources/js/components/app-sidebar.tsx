import { Link, usePage } from '@inertiajs/react';
import { CalendarDays, ClipboardList, FileText, Globe, LayoutGrid, Mail, Settings, UsersRound, X, ScanLine, Award, ChartNoAxesCombined, Trophy } from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem, useSidebar } from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { edit as profileEdit } from '@/routes/profile';
import { congressDates, roleLabels } from '@/types/workspace';
import type { NavItem } from '@/types';

function SidebarContents() {
    const { workspace } = usePage().props;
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
                <p className="text-xs font-semibold text-primary">{roleLabels[workspace.role]}</p>
                <p className="mt-1 break-words font-heading text-sm font-bold text-brand-deep">{congress?.title ?? 'No active congress'}</p>
                {congress && <p className="mt-1 text-xs text-muted-foreground">{congressDates(congress)}</p>}
            </div>}
        </SidebarHeader>
        <SidebarContent className="gap-3 py-3">
            {workspace && <NavMain label="Overview" items={[{ title: 'Dashboard', href: dashboard(), icon: LayoutGrid }]} />}
            {(admin || workspace?.role === 'registration_committee') && <>
                <NavMain label="Registration" items={[{title:'Registrations and Payments',href:'/manage/registrations',icon:ClipboardList},{title:'Attendee Registry',href:'/manage/attendee-status',icon:UsersRound}]} />
                <NavMain label="Congress day" items={[{title:'Attendance & QR Scanner',href:'/manage/attendance',icon:ScanLine}]} />
                <NavMain label="After the congress" items={[{title:'Evaluation',href:'/manage/evaluation',icon:FileText},{title:'Certificates',href:'/manage/certificates',icon:Award},{title:'Reports',href:'/manage/reports',icon:ChartNoAxesCombined}]} />
            </>}
            {(admin || workspace?.role === "competition_committee") && <NavMain label="Competitions" items={[{title:"Competitions",href:"/manage/competitions",icon:Trophy}]} />}
            {admin && <>
                <NavMain label="Congress" items={[{ title: 'Congress Management', href: '/admin/congress-editions', icon: CalendarDays }]} />
                <NavMain label="System Settings" items={[{title:"System Appearance & Email",href:"/admin/system-customization",icon:Settings},{title:"Privacy Policies",href:"/admin/registration-privacy",icon:FileText}]} />
                <NavMain label="Personnel" items={[{ title: 'Personnel Management', href: '/admin/personnel', icon: UsersRound }, { title: 'Committee Invitations', href: '/admin/committee-invitations', icon: Mail }]} />
            </>}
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
