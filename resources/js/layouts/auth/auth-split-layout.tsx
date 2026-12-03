import { Link } from '@inertiajs/react';
import { ArrowLeft, CodeXml, ShieldCheck } from 'lucide-react';
import MritcongBrand from '@/components/mritcong-brand';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

export default function AuthSplitLayout({ children, title, description }: AuthLayoutProps) {
    return (
        <div className="mrit-auth">
            <aside className="mrit-auth-brand">
                <Link href={home()} aria-label="MRITCONG home"><MritcongBrand inverse /></Link>
                <div className="mrit-auth-story">
                    <span className="mrit-auth-pill">Personnel workspace</span>
                    <p className="mrit-auth-display">One platform.<br />Every committee.<br /><em>One seamless event.</em></p>
                    <p className="mrit-auth-lead">Securely manage registrations, competitions, attendance and certificates in one unified workspace.</p>
                </div>
                <CodeXml className="mrit-auth-glyph" aria-hidden="true" />
                <div className="mrit-auth-brand-end"><ShieldCheck aria-hidden="true" /> Role-based access · Authorized personnel only</div>
            </aside>
            <main className="mrit-auth-panel">
                <Link href={home()} className="mrit-auth-back"><ArrowLeft size={17} aria-hidden="true" /> Back to home</Link>
                <div className="mrit-auth-form-wrap">
                    <div className="mrit-auth-mobile-brand"><Link href={home()} aria-label="MRITCONG home"><MritcongBrand /></Link></div>
                    <div className="mrit-auth-icon"><ShieldCheck size={27} aria-hidden="true" /></div>
                    <p className="mrit-auth-eyebrow">Personnel access</p>
                    <h1>{title}</h1>
                    <p className="mrit-auth-description">{description}</p>
                    {children}
                    <p className="mrit-auth-security"><ShieldCheck size={15} aria-hidden="true" /> Authorized personnel only</p>
                </div>
                <p className="mrit-auth-help">Having trouble signing in? Contact your system administrator.</p>
            </main>
        </div>
    );
}
