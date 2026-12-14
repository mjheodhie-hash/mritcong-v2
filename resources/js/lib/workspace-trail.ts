import type { BreadcrumbItem } from '@/types';

const congressBase = '/admin/congress-editions';
const sections: Record<string, string> = {
    settings: 'Settings', 'payment-methods': 'Payment Methods', program: 'Institutions',
    competitions: 'Competitions', evaluation: 'Evaluation', certificates: 'Certificates', appearance: 'Appearance & Email',
};
const pages: Record<string, string> = {
    '/dashboard': 'Dashboard', '/admin/registration-privacy': 'Privacy Policies', '/admin/audit-logs': 'Audit Logs',
    '/admin/personnel': 'Personnel Management', '/admin/committee-invitations': 'Committee Invitations',
    '/manage/registrations': 'Registrations / Payments', '/manage/attendee-status': 'Attendee Registry',
    '/manage/reports': 'Reports', '/manage/competitions': 'Competitions', '/manage/attendance': 'Attendance & QR Scanner',
    '/manage/evaluation': 'Evaluation', '/manage/certificates': 'Certificates',
};
const root: BreadcrumbItem = { title: 'Congress Management', href: congressBase };
const settings = (id: string): BreadcrumbItem => ({ title: 'Settings', href: `${congressBase}/${id}/settings` });

export function defaultsEdition(url: string): string | null {
    const current = new URL(url, 'https://workspace.invalid');
    const id = current.searchParams.get('from_edition');
    return current.pathname === '/admin/system-customization' && id && /^[1-9][0-9]{0,17}$/.test(id) ? id : null;
}

export function workspaceTrail(url: string, provided: BreadcrumbItem[]): BreadcrumbItem[] {
    const current = new URL(url, 'https://workspace.invalid');
    const path = current.pathname.replace(/\/$/, '') || '/';
    if (path === congressBase) return [root];
    const match = path.match(/^\/admin\/congress-editions\/([1-9][0-9]*)\/([^/]+)$/);
    if (match && sections[match[2]]) {
        const [, id, section] = match;
        const trail = [root, settings(id)];
        if (section !== 'settings') trail.push({ title: sections[section], href: path });
        return trail;
    }
    if (path === '/admin/system-customization') {
        const id = defaultsEdition(url);
        return [root, ...(id ? [settings(id)] : []), { title: 'Appearance & Email defaults', href: path + current.search }];
    }
    if (pages[path]) return [{ title: pages[path], href: path + current.search }];
    if (path.startsWith('/settings/')) {
        const title = path === '/settings/security' ? 'Security' : path === '/settings/appearance' ? 'Appearance' : 'Profile';
        return [{ title: 'Account Settings', href: '/settings/profile' }, { title, href: path }];
    }
    return provided.map(item => ({ ...item, title: item.title === 'Congress Editions' ? 'Congress Management' : item.title }));
}
