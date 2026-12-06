import { usePage } from '@inertiajs/react';
import { CheckCircle2, X } from 'lucide-react';
import { useState } from 'react';
import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import type { AppLayoutProps } from '@/types';

export default function AppSidebarLayout({
    children,
    breadcrumbs = [],
}: AppLayoutProps) {
    const notice = usePage().props.workspaceNotice as { id: string; message: string } | null | undefined;
    const [dismissed, setDismissed] = useState<string | null>(null);
    return (
        <AppShell variant="sidebar">
            <AppSidebar />
            <AppContent variant="sidebar" className="mrit-workspace min-w-0 overflow-x-clip bg-background">
                <AppSidebarHeader breadcrumbs={breadcrumbs} />
                {notice && notice.id !== dismissed && (
                    <div className="mrit-workspace-notice fixed right-4 top-20 z-40 flex w-96 max-w-[calc(100vw-2rem)] min-w-0 items-start gap-3 rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-900 shadow-lg">
                        <CheckCircle2 aria-hidden="true" className="mt-0.5 size-5 shrink-0" />
                        <p role="status" className="min-w-0 flex-1 break-words">{notice.message}</p>
                        <button type="button" aria-label="Dismiss message" onClick={() => setDismissed(notice.id)} className="shrink-0 rounded p-1 focus-visible:outline-2 focus-visible:outline-offset-2"><X aria-hidden="true" className="size-4" /></button>
                    </div>
                )}
                {children}
            </AppContent>
        </AppShell>
    );
}
