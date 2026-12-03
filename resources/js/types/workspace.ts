export type WorkspaceRole = 'system_administrator' | 'registration_committee' | 'competition_committee';
export type CongressSummary = { id: number; title: string; start_date: string | null; end_date: string | null; venue: string | null };
export type Workspace = { role: WorkspaceRole; currentCongress: CongressSummary | null };
export const roleLabels: Record<WorkspaceRole, string> = {
    system_administrator: 'System Administrator',
    registration_committee: 'Registration Committee',
    competition_committee: 'Competition Committee',
};
export function congressDates(congress: CongressSummary): string {
    const format = (value: string) => new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium', timeZone: 'Asia/Manila' }).format(new Date(`${value}T12:00:00+08:00`));
    if (!congress.start_date) return 'Date not set';
    return format(congress.start_date) + (congress.end_date && congress.end_date !== congress.start_date ? ` to ${format(congress.end_date)}` : '');
}
