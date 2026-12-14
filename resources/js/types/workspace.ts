export type WorkspaceRole = 'system_administrator' | 'registration_committee' | 'competition_committee';
export type CongressSummary = { id: number; title: string; congress_date: string | null; legacy_date_range: {start_date: string | null; end_date: string | null} | null; venue: string | null };
export type Workspace = { role: WorkspaceRole; currentCongress: CongressSummary | null; configurationEditionId: number | null; congressDay: boolean; competitions: {id:number;title:string}[] };
export const roleLabels: Record<WorkspaceRole, string> = {
    system_administrator: 'System Administrator',
    registration_committee: 'Registration Committee',
    competition_committee: 'Competition Committee',
};
export function congressDates(congress: CongressSummary): string {
    const format = (value: string) => new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium', timeZone: 'Asia/Manila' }).format(new Date(`${value}T12:00:00+08:00`));
    if (congress.congress_date) return format(congress.congress_date);
    if (congress.legacy_date_range) { const r = congress.legacy_date_range; return `Recorded dates: ${r.start_date ? format(r.start_date) : 'Unknown'} to ${r.end_date ? format(r.end_date) : 'Unknown'}`; }
    return 'Date not set';
}
