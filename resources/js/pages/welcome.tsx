import { Head } from '@inertiajs/react';
import { ArrowRight, CalendarDays, ClipboardList, GraduationCap, Info, ScanLine, Trophy, UserRound, UsersRound } from 'lucide-react';
import PublicLayout from '@/layouts/public-layout';

// Interim public content for B1.2. B1.3 will bind the actual published edition,
// schedule and eligibility data. Do not insert prototype event statistics here.
const steps = [
    { title: 'Choose how to join', description: 'Review the published participant or competition registration requirements.', Icon: UsersRound },
    { title: 'Submit registration', description: 'Provide the required details and payment evidence when registration is enabled.', Icon: ClipboardList },
    { title: 'Receive verification', description: 'Wait for the authorized committee to review the submission and notify you.', Icon: ScanLine },
    { title: 'Attend and complete evaluation', description: 'Follow the official attendance, evaluation and certificate requirements for the edition.', Icon: GraduationCap },
];

export default function Welcome() {
    return (
        <PublicLayout>
            <Head title="Home" />
            <section id="home" className="mrit-hero">
                <div className="mrit-container mrit-hero-grid">
                    <div>
                        <span className="mrit-eyebrow mrit-hero-pill">MIMAROPA Regional IT Congress</span>
                        <h1>Learn. Compete. <em>Connect.</em></h1>
                        <p className="mrit-lead">Your central platform for congress information, participant registration, competitions, attendance and evaluation.</p>
                        <div className="mrit-actions">
                            <a href="#register" className="mrit-button mrit-button--primary">Registration information <ArrowRight size={18} aria-hidden="true" /></a>
                            <a href="#about" className="mrit-button mrit-button--outline">Explore the congress</a>
                        </div>
                        <p className="mrit-availability"><Info size={17} aria-hidden="true" /> Online registration is not available through this page yet.</p>
                    </div>
                    <div className="mrit-hero-art" aria-hidden="true">
                        <span className="mrit-orbit mrit-orbit--outer" />
                        <span className="mrit-orbit mrit-orbit--inner" />
                        <span className="mrit-art-leaf mrit-art-leaf--one" />
                        <span className="mrit-art-leaf mrit-art-leaf--two" />
                        <div className="mrit-hero-mark"><img src="/brand/mritc-logo.webp" alt="" width={1254} height={1254} fetchPriority="high" /></div>
                    </div>
                </div>
            </section>
            <section id="about" className="mrit-section">
                <div className="mrit-container">
                    <div className="mrit-section-heading">
                        <span className="mrit-eyebrow">About the congress</span>
                        <h2>A shared space for technology and collaboration</h2>
                        <p>MRITCONG supports the regional congress experience for students, educators, institutions, participants and authorized organizers.</p>
                    </div>
                    <div className="mrit-feature-grid">
                        <article className="mrit-public-card"><span className="mrit-icon-tile"><UsersRound size={22} aria-hidden="true" /></span><h3>Participant registration</h3><p>Individual and school delegation pathways, subject to the official edition requirements.</p></article>
                        <article className="mrit-public-card"><span className="mrit-icon-tile"><Trophy size={22} aria-hidden="true" /></span><h3>Competitions</h3><p>Competition information and authorized team registration when offered by the organizers.</p></article>
                        <article className="mrit-public-card"><span className="mrit-icon-tile"><ScanLine size={22} aria-hidden="true" /></span><h3>Attendance and evaluation</h3><p>Event participation and evaluation requirements support eligible certificate issuance.</p></article>
                    </div>
                </div>
            </section>
            <section id="competitions" className="mrit-section mrit-section--forest">
                <div className="mrit-container">
                    <div className="mrit-section-heading">
                        <span className="mrit-eyebrow">Competitions</span>
                        <h2>Bring a team. Take on a challenge.</h2>
                        <p>Official competition mechanics, fees, eligibility and deadlines will be displayed when the corresponding public module is available.</p>
                    </div>
                    <a className="mrit-button mrit-button--lime" href="#competition-registration">Competition registration information <ArrowRight size={18} aria-hidden="true" /></a>
                </div>
            </section>
            <section id="schedule" className="mrit-section">
                <div className="mrit-container">
                    <div className="mrit-section-heading"><span className="mrit-eyebrow">Schedule</span><h2>Congress program</h2><p>Refer to the published edition program once the public schedule is available.</p></div>
                    <div className="mrit-notice"><span className="mrit-icon-tile"><CalendarDays size={22} aria-hidden="true" /></span><div><strong>Program information</strong><p>This page does not yet display edition-specific dates or activities.</p></div></div>
                </div>
            </section>
            <section id="how" className="mrit-section mrit-section--tint">
                <div className="mrit-container">
                    <div className="mrit-section-heading"><span className="mrit-eyebrow">How it works</span><h2>From registration to participation</h2><p>A guide to the intended congress process. Actual availability and requirements depend on the published edition.</p></div>
                    <div className="mrit-steps">{steps.map(({title, description, Icon}, index) => <article className="mrit-public-card" key={title}><span className="mrit-step-number">{index + 1}</span><Icon size={24} aria-hidden="true" className="mrit-step-icon" /><h3>{title}</h3><p>{description}</p></article>)}</div>
                </div>
            </section>
            <section id="register" className="mrit-section">
                <div className="mrit-container">
                    <div className="mrit-section-heading"><span className="mrit-eyebrow">Registration</span><h2>How would you like to register?</h2><p>Choose the pathway that applies to you. Registration submissions are not enabled through this page yet.</p></div>
                    <div className="mrit-path-grid">
                        <article id="participant-registration" className="mrit-public-card mrit-path--lime" tabIndex={-1}><span className="mrit-icon-tile"><UserRound size={24} aria-hidden="true" /></span><h3>As a Participant</h3><p>For individual participants or authorized school representatives registering a delegation.</p><span className="mrit-unavailable"><Info size={16} aria-hidden="true" /> Online form not available</span></article>
                        <article id="competition-registration" className="mrit-public-card" tabIndex={-1}><span className="mrit-icon-tile"><UsersRound size={24} aria-hidden="true" /></span><h3>For a Competition</h3><p>For teams meeting the official competition and participant eligibility requirements.</p><span className="mrit-unavailable"><Info size={16} aria-hidden="true" /> Online form not available</span></article>
                    </div>
                </div>
            </section>
            <section className="mrit-section mrit-section--tint">
                <div className="mrit-container mrit-path-grid">
                    <article id="privacy" className="mrit-public-card"><h2>Public privacy information</h2><p>The approved participant privacy notice must be available before public registration is enabled. This page does not accept registration submissions.</p></article>
                    <article id="contact" className="mrit-public-card"><h2>Organizer contact</h2><p>Official contact details will be provided through the authorized congress information channels. No unverified contact details are listed here.</p></article>
                </div>
            </section>
        </PublicLayout>
    );
}
