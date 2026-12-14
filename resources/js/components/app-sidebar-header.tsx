import { usePage } from '@inertiajs/react';
import { ShieldCheck, MapPin } from 'lucide-react';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { workspaceTrail } from '@/lib/workspace-trail';
import { roleLabels } from '@/types/workspace';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

export function AppSidebarHeader({ breadcrumbs = [] }: { breadcrumbs?: BreadcrumbItemType[] }) {
    const { url, props: { workspace } } = usePage();
    const trail = workspaceTrail(url, breadcrumbs);
    return <header className="mrit-workspace-header sticky top-0 z-10 flex min-h-16 shrink-0 items-start gap-3 border-b border-border px-3 py-3 md:items-center md:px-6">
        <SidebarTrigger className="shrink-0" />
        <div className="min-w-0 flex-1 space-y-1 break-words text-sm">
            <div className="flex items-start gap-2"><MapPin className="mt-0.5 size-4 shrink-0 text-primary" aria-hidden="true"/><div className="min-w-0"><Breadcrumbs breadcrumbs={trail} /></div></div>
            {workspace && <p className="text-xs text-muted-foreground lg:hidden">{roleLabels[workspace.role]}</p>}
        </div>
        {workspace && <span className="hidden shrink-0 items-center gap-2 rounded-full border border-border bg-card px-3 py-1.5 text-xs font-semibold text-foreground lg:flex"><ShieldCheck size={15} aria-hidden="true" className="text-primary"/>{roleLabels[workspace.role]}</span>}
    </header>;
}
