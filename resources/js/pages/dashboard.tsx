import { Head, Link } from '@inertiajs/react';
import { Archive, ArrowRight, CalendarCheck, CalendarDays, UsersRound } from 'lucide-react';
import { dashboard } from '@/routes';
import { congressDates, roleLabels } from '@/types/workspace';
import type { CongressSummary, Workspace } from '@/types/workspace';

type Stats = { totalCongresses: number; pastCongresses: number; activeCongresses: number; committeeAccounts: number };
type Props = { workspace: Workspace; stats: Stats | null; recentCongresses: CongressSummary[] };
const action = 'inline-flex w-fit items-center gap-2 rounded-lg bg-primary px-4 py-2.5 text-sm font-semibold text-primary-foreground hover:opacity-90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring';
export default function Dashboard({ workspace, stats, recentCongresses }: Props) {
    const admin = workspace.role === 'system_administrator';
    const congress = workspace.currentCongress;
    const metrics = stats ? [
        { title: 'Total Congresses', value: stats.totalCongresses, Icon: CalendarDays, note: 'Includes drafts and past congresses' },
        { title: 'Past Congresses', value: stats.pastCongresses, Icon: Archive, note: 'Archived congresses' },
        { title: 'Active Congresses', value: stats.activeCongresses, Icon: CalendarCheck, note: 'Published current congress' },
        { title: 'Active Committee Accounts', value: stats.committeeAccounts, Icon: UsersRound, note: 'All active committee accounts' },
    ] : [];
    return <>
        <Head title="Dashboard" />
        <div className="mx-auto flex w-full max-w-7xl flex-col gap-5 px-4 py-6 sm:px-6 lg:px-8">
            <div><p className="text-xs font-semibold tracking-wide text-primary uppercase">{roleLabels[workspace.role]}</p><h1 className="mt-1 font-heading text-3xl font-extrabold text-brand-deep">Dashboard</h1><p className="mt-1 text-sm text-muted-foreground">{admin ? 'Here is an overview of your congress setup.' : 'View your assigned congress and workspace.'}</p></div>
            <section className="rounded-2xl border border-border bg-accent p-5 sm:p-6"><p className="text-xs font-bold tracking-wide text-primary uppercase">Congress Status</p><h2 className="mt-2 break-words font-heading text-2xl font-extrabold text-brand-deep">{congress?.title ?? 'No active congress'}</h2>
                {congress ? <p className="mt-2 text-sm text-muted-foreground">{congressDates(congress)}{congress.venue ? ` · ${congress.venue}` : ''}</p> : <p className="mt-2 text-sm text-muted-foreground">{admin ? 'Publish a congress to prepare registration and event activities.' : 'No congress is currently assigned.'}</p>}
                {admin && <div className="mt-4 flex flex-wrap gap-2"><Link className={action} href="/admin/congress-editions">Manage Congress <ArrowRight size={16} /></Link>{congress && <Link className="inline-flex items-center rounded-lg border border-input bg-card px-4 py-2.5 text-sm font-semibold" href={`/admin/congress-editions/${congress.id}/settings`}>Congress Settings</Link>}</div>}
            </section>
            {admin && stats && <section aria-label="Congress overview" className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">{metrics.map(({ title, value, Icon, note }) => <article key={title} className="min-w-0 rounded-xl border border-border bg-card p-4 shadow-sm"><div className="flex items-center gap-2"><span className="grid size-9 shrink-0 place-items-center rounded-lg bg-accent text-primary"><Icon size={19} aria-hidden="true" /></span><h2 className="text-sm font-semibold">{title}</h2></div><p className="mt-3 font-heading text-3xl font-extrabold text-brand-deep tabular-nums">{value.toLocaleString('en-PH')}</p><p className="mt-1 text-xs text-muted-foreground">{note}</p></article>)}</section>}
            {admin ? <div className="grid gap-4 lg:grid-cols-2"><section className="rounded-xl border border-border bg-card p-5"><h2 className="font-heading text-lg font-bold text-brand-deep">Past Congresses</h2>{recentCongresses.length ? <div className="mt-3 divide-y divide-border">{recentCongresses.map(item => <div key={item.id} className="flex gap-3 py-3"><Archive className="mt-1 shrink-0 text-primary" size={18} aria-hidden="true"/><div className="min-w-0"><p className="break-words font-semibold">{item.title}</p><p className="mt-1 text-xs text-muted-foreground">{congressDates(item)}{item.venue ? ` · ${item.venue}` : ''}</p></div></div>)}</div> : <p className="mt-3 text-sm text-muted-foreground">No past congresses yet.</p>}<Link className="mt-3 inline-flex items-center gap-2 text-sm font-semibold text-primary underline" href="/admin/congress-editions">View congresses <ArrowRight size={15} /></Link></section>
            <section className="rounded-xl border border-border bg-card p-5"><h2 className="font-heading text-lg font-bold text-brand-deep">Quick Links</h2><div className="mt-3 grid gap-2">{[{ title: 'Congress Management', href: '/admin/congress-editions' }, { title: 'Personnel Management', href: '/admin/personnel' }, { title: 'Committee Invitations', href: '/admin/committee-invitations' }, ...(congress ? [{ title: 'Congress Schedule and Schools', href: `/admin/congress-editions/${congress.id}/program` }, { title: 'Payment Methods', href: `/admin/congress-editions/${congress.id}/payment-methods` }] : [])].map(item => <Link key={item.href} href={item.href} className="flex items-center justify-between gap-2 rounded-lg border border-border p-3 text-sm font-semibold hover:bg-accent">{item.title}<ArrowRight size={16} className="shrink-0 text-primary" /></Link>)}</div></section></div> : <section className="rounded-xl border border-border bg-card p-5"><h2 className="font-heading text-lg font-bold text-brand-deep">Your Workspace</h2><p className="mt-2 text-sm text-muted-foreground">{workspace.role === 'registration_committee' ? 'Registration and attendance tools will be available when their modules are ready.' : 'Competition tools will be available when the competition module is ready.'}</p></section>}
            <p className="text-xs text-muted-foreground">Registration, attendance and competition statistics will appear when the corresponding modules are ready.</p>
        </div>
    </>;
}
Dashboard.layout = { breadcrumbs: [{ title: 'Dashboard', href: dashboard() }] };
