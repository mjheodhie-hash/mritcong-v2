import { Link, usePage } from '@inertiajs/react';
import { ChevronDown, Menu, Trophy, UserRound, UsersRound, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { PropsWithChildren } from 'react';
import MritcongBrand from '@/components/mritcong-brand';
import { dashboard, login } from '@/routes';

const sections = [
    { label: 'Home', id: 'home' },
    { label: 'About', id: 'about' },
    { label: 'Competitions', id: 'competitions' },
    { label: 'Schedule', id: 'schedule' },
    { label: 'How it Works', id: 'how' },
];

export default function PublicLayout({ children }: PropsWithChildren) {
    const { auth } = usePage().props;
    const [mobileOpen, setMobileOpen] = useState(false);
    const [registerOpen, setRegisterOpen] = useState(false);
    const header = useRef<HTMLElement>(null);
    const registerGroup = useRef<HTMLDivElement>(null);
    const registerButton = useRef<HTMLButtonElement>(null);
    const mobileButton = useRef<HTMLButtonElement>(null);
    const personnelLabel = auth.user ? 'Dashboard' : 'Personnel Login';
    const personnelHref = auth.user ? dashboard() : login();

    function closeNavigation() {
        setRegisterOpen(false);
        setMobileOpen(false);
    }

    useEffect(() => {
        function onPointerDown(event: PointerEvent) {
            if (!(event.target instanceof Node)) return;
            if (!registerGroup.current?.contains(event.target)) setRegisterOpen(false);
            if (!header.current?.contains(event.target)) setMobileOpen(false);
        }
        function onKeyDown(event: KeyboardEvent) {
            if (event.key !== 'Escape') return;
            if (registerOpen) {
                setRegisterOpen(false);
                registerButton.current?.focus();
            } else if (mobileOpen) {
                setMobileOpen(false);
                mobileButton.current?.focus();
            }
        }
        const desktop = window.matchMedia('(min-width: 1101px)');
        function onResize() {
            setMobileOpen(false);
            setRegisterOpen(false);
        }
        document.addEventListener('pointerdown', onPointerDown);
        document.addEventListener('keydown', onKeyDown);
        desktop.addEventListener('change', onResize);
        return () => {
            document.removeEventListener('pointerdown', onPointerDown);
            document.removeEventListener('keydown', onKeyDown);
            desktop.removeEventListener('change', onResize);
        };
    }, [mobileOpen, registerOpen]);

    return (
        <div className="mrit-public">
            <a className="mrit-skip" href="#main-content">Skip to content</a>
            <header ref={header} className="mrit-site-header">
                <div className="mrit-container mrit-nav-inner">
                    <a href="/#home" onClick={closeNavigation} aria-label="MRITCONG home">
                        <MritcongBrand />
                    </a>
                    <button
                        type="button"
                        className="mrit-nav-toggle"
                        ref={mobileButton}
                        aria-label={mobileOpen ? 'Close navigation' : 'Open navigation'}
                        aria-expanded={mobileOpen}
                        aria-controls="mrit-public-navigation"
                        onClick={() => {
                            setMobileOpen(!mobileOpen);
                            setRegisterOpen(false);
                        }}
                    >
                        {mobileOpen ? <X size={22} aria-hidden="true" /> : <Menu size={22} aria-hidden="true" />}
                    </button>
                    <nav id="mrit-public-navigation" className={`mrit-nav${mobileOpen ? ' is-open' : ''}`} aria-label="Main navigation">
                        {sections.map(({ label, id }) => (
                            <a key={id} className="mrit-nav-link" href={`/#${id}`} onClick={closeNavigation}>{label}</a>
                        ))}
                        <div className="mrit-register-group" ref={registerGroup}>
                            <button
                                type="button"
                                ref={registerButton}
                                className="mrit-nav-link mrit-register-trigger"
                                aria-expanded={registerOpen}
                                aria-controls="mrit-register-options"
                                onClick={() => setRegisterOpen(!registerOpen)}
                            >
                                Register <ChevronDown size={15} aria-hidden="true" />
                            </button>
                            <div className="mrit-register-menu" id="mrit-register-options" hidden={!registerOpen}>
                                <a href="/#individual-registration" onClick={closeNavigation}>
                                    <span className="mrit-icon-tile"><UserRound size={20} aria-hidden="true" /></span>
                                    <span><strong>Individual Registration</strong><small>Register yourself for the congress</small></span>
                                </a>
                                <a href="/#bulk-registration" onClick={closeNavigation}>
                                    <span className="mrit-icon-tile"><UsersRound size={20} aria-hidden="true" /></span>
                                    <span><strong>Bulk Registration</strong><small>Register multiple participants</small></span>
                                </a>
                                <a href="/#competition-registration" onClick={closeNavigation}>
                                    <span className="mrit-icon-tile"><Trophy size={20} aria-hidden="true" /></span>
                                    <span><strong>Competition Registration</strong><small>Register for an official competition</small></span>
                                </a>
                            </div>
                        </div>
                        <Link href={personnelHref} className="mrit-button mrit-button--primary" onClick={closeNavigation}>{personnelLabel}</Link>
                    </nav>
                </div>
            </header>
            <main id="main-content" tabIndex={-1} className="mrit-public-main">{children}</main>
            <footer className="mrit-site-footer">
                <div className="mrit-container">
                    <div className="mrit-footer-row">
                        <a href="/#home" aria-label="MRITCONG home"><MritcongBrand inverse /></a>
                        <nav aria-label="Footer navigation">
                            <a href="/#about">About</a>
                            <a href="/#competitions">Competitions</a>
                            <a href="/#schedule">Schedule</a>
                            <a href="/#how">How it Works</a>
                            <a href="/#register">Register</a>
                            <Link href={personnelHref}>{personnelLabel}</Link>
                        </nav>
                    </div>
                    <div className="mrit-footer-bottom">
                        <span>MIMAROPA Regional IT Congress Management System</span>
                        <nav aria-label="Public information">
                            <a href="/#privacy">Privacy</a>
                            <a href="/#contact">Contact</a>
                        </nav>
                    </div>
                </div>
            </footer>
        </div>
    );
}
