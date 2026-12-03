import { usePage } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { roleLabels } from '@/types/workspace';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

export function AppSidebarHeader({ breadcrumbs = [] }: { breadcrumbs?: BreadcrumbItemType[] }) {
    const { workspace } = usePage().props;
    const trail = breadcrumbs.map(item => ({...item, title: item.title === 'Congress Editions' ? 'Congress Management' : item.title}));
    return <header className="sticky top-0 z-10 flex min-h-16 shrink-0 items-center gap-3 border-b border-border bg-card px-3 py-3 md:px-6">
        <SidebarTrigger className="shrink-0" />
        <div className="min-w-0 flex-1 break-words text-sm"><Breadcrumbs breadcrumbs={trail} /></div>
        {workspace && <span className="hidden shrink-0 items-center gap-2 rounded-full bg-accent px-3 py-1.5 text-xs font-semibold text-brand-deep lg:flex"><ShieldCheck size={15} aria-hidden="true" />{roleLabels[workspace.role]}</span>}
    </header>;
}
