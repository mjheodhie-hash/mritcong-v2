import { Head } from '@inertiajs/react';
import { ArrowRight, CalendarDays, ClipboardList, GraduationCap, Info, Mail, Phone, ExternalLink, ScanLine, Trophy, UserRound, UsersRound, MapPin, Building2, FileCheck2, Search } from 'lucide-react';
import PublicLayout from '@/layouts/public-layout';

type Edition = { number: number; year: number; title: string; theme: string | null; is_qa: boolean; description: string | null; host: string | null; venue: string | null; venue_address: string | null; congress_date: string | null; legacy_date_range: {start_date: string | null; end_date: string | null} | null; status: 'published' | 'archived' | 'draft' };
type RegistrationState = { state: 'archived' | 'closed' | 'not_configured' | 'scheduled' | 'configured_open'; opens_at: string | null; closes_at: string | null };
type Competition = { id:number; available:boolean; title: string; format: string; mechanics: string | null; venue: string | null };
export type HomepageProps = { edition: Edition | null; registration: Record<'individual' | 'bulk' | 'competition', RegistrationState>; competitions: Competition[]; individualAvailable: boolean; bannerUrl: string | null; organizers: string[]; organizerContact: {organization:string;person:string;phone:string;email:string;website:string} };
const dateLabel = (value: string) => new Intl.DateTimeFormat('en-PH', { dateStyle: 'long', timeZone: 'Asia/Manila' }).format(new Date(`${value}T12:00:00+08:00`));
const timeLabel = (value: string) => new Intl.DateTimeFormat('en-PH', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Manila' }).format(new Date(value));
const registrationLabel = (state: RegistrationState) => ({ archived: 'Past Congress · Closed', closed: 'Closed', not_configured: 'Not available yet', scheduled: 'Scheduled', configured_open: 'Check registration requirements' }[state.state]);
function RegistrationInfo({ title, state }: { title: string; state: RegistrationState }) {
    return <div className="mrit-registration-info"><strong>{title}</strong><span>{registrationLabel(state)}</span>{state.opens_at && <small>Opens: {timeLabel(state.opens_at)} PHT</small>}{state.closes_at && <small>Closes: {timeLabel(state.closes_at)} PHT</small>}</div>;
}
const steps = [
    { title: 'Choose how to join', description: 'Review the published participant or competition registration requirements.', Icon: UsersRound },
    { title: 'Submit registration', description: 'Provide the required details and payment evidence when registration is enabled.', Icon: ClipboardList },
    { title: 'Receive verification', description: 'Wait for the authorized committee to review the submission and notify you.', Icon: ScanLine },
    { title: 'Attend and complete evaluation', description: 'Follow the official attendance, evaluation and certificate requirements for the edition.', Icon: GraduationCap },
];

export default function Welcome(props: HomepageProps) {
    return <><Head title="Home"/><Homepage {...props}/></>;
}

export function Homepage({ edition, registration, competitions, individualAvailable, bannerUrl, organizers, organizerContact, logoUrl, preview=false }: HomepageProps & {logoUrl?:string;preview?:boolean}) {
    return (
        <PublicLayout preview={preview} logoUrl={logoUrl}>
            <section id="home" className="mrit-hero">
                <div className="mrit-container mrit-hero-grid">
                    <div>
                        <span className="mrit-eyebrow mrit-hero-pill">{edition ? (edition.status === 'archived' ? 'Past Congress' : 'MIMAROPA Regional IT Congress') : 'MIMAROPA Regional IT Congress'}</span>
                        <h1 className={edition ? "mrit-edition-title" : undefined}>{edition ? edition.title : <>Learn. Compete. <em>Connect.</em></>}</h1>
                        <p className="mrit-lead">{edition?.theme || 'Your central platform for congress information, participant registration, competitions, attendance and evaluation.'}</p>
                        {edition && <div className="mrit-edition-meta"><span><CalendarDays size={18} aria-hidden="true" />{edition.congress_date ? 'Congress date: ' + dateLabel(edition.congress_date) : edition.legacy_date_range ? `Recorded dates: ${edition.legacy_date_range.start_date ? dateLabel(edition.legacy_date_range.start_date) : 'Unknown'} – ${edition.legacy_date_range.end_date ? dateLabel(edition.legacy_date_range.end_date) : 'Unknown'} (official date unconfirmed)` : 'Date not published'}</span>{edition.venue && <span><MapPin size={18} aria-hidden="true"/>{edition.venue}</span>}{edition.host && <span><Building2 size={18} aria-hidden="true"/>{edition.host}</span>}</div>}
                        <div className="mrit-actions">
                            <a href="#register" className="mrit-button mrit-button--primary">Register <ArrowRight size={18}/></a><a href="/track-registration" className="mrit-button mrit-button--outline">Track registration</a>
                        </div>
                        <p className="mrit-availability"><Info size={17} aria-hidden="true" /> {edition?.status === 'archived' ? 'This congress has concluded. No upcoming congress is currently published.' : 'Check the registration options below for availability.'}</p>
                    </div>
                    <div className="mrit-hero-art" aria-hidden="true">
                        <span className="mrit-orbit mrit-orbit--outer" />
                        <span className="mrit-orbit mrit-orbit--inner" />
                        <span className="mrit-art-leaf mrit-art-leaf--one" />
                        <span className="mrit-art-leaf mrit-art-leaf--two" />
                        <div className="mrit-hero-mark"><img src={logoUrl??"/brand/current/logo"} alt="" width={1254} height={1254} fetchPriority="high" /></div>
                    </div>
                </div>
            </section>
            {bannerUrl && <div className="mrit-container py-5"><img src={bannerUrl} alt="Congress banner" className="mx-auto max-h-[36rem] w-full rounded-xl object-contain" /></div>}
            <section id="about" className="mrit-section mrit-about-section">
                <div className={`mrit-container mrit-about-grid${edition?.venue_address||organizers.length ? "" : " mrit-about-grid--single"}`}>
                    <div className="mrit-about-copy"><h2>About the congress</h2><p>{edition?.description || 'A regional gathering for students, educators and technology professionals to learn, compete and collaborate.'}</p></div>
                    {(edition?.venue_address||organizers.length>0)&&<div className="mrit-about-details">
                        {edition?.venue_address && <div><MapPin aria-hidden="true"/><div><h3>Location</h3><p>{edition.venue_address}</p></div></div>}
                        {organizers.length > 0 && <div><Building2 aria-hidden="true"/><div><h3>Organizers</h3><ul>{organizers.map(name=><li key={name}>{name}</li>)}</ul></div></div>}
                    </div>}
                </div>
            </section>
            <section id="register" className="mrit-section">
                <div className="mrit-container">
                    <div className="mrit-section-heading"><h2>Registration</h2></div>
                    <div id="participant-registration" className="mrit-feature-grid">
                        {([{id:'individual-registration',title:'Individual Registration',description:'Register yourself for the congress.',kind:'individual',Icon:UserRound},{id:'bulk-registration',title:'Bulk Registration',description:'Register multiple participants as a group representative.',kind:'bulk',Icon:UsersRound}] as const).map(({id,title,description,kind,Icon}) => <article key={id} id={id} className="mrit-public-card" tabIndex={-1}><span className="mrit-icon-tile"><Icon size={24} aria-hidden="true" /></span><h3>{title}</h3><p>{description}</p><RegistrationInfo title="Registration status" state={registration[kind]} />{kind==='individual'&&!individualAvailable&&registration.individual.state==='configured_open'&&<p className="text-sm font-semibold">Registration is currently unavailable.</p>}{kind === "individual" ? <a className="mrit-button mrit-button--outline" href="/register/individual">Register as an individual</a> : <a className="mrit-button mrit-button--outline" href="/register/bulk">Register a group</a>}</article>)}
                    </div>
                </div>
            </section>
            <section id="competitions" className="mrit-section mrit-section--forest">
                <div className="mrit-container">
                    <div className="mrit-section-heading">
                        <h2>Competitions</h2>
                        <p>{competitions.length ? 'Only confirmed congress attendees may register for competitions. Wait for your congress registration confirmation email before applying. Competition fees and rosters are reviewed separately.' : 'No competition information has been published for this congress.'}</p>
                    </div>
                    {competitions.length > 0 && <div className="mrit-feature-grid mrit-competition-list">{competitions.map(competition => <article className="mrit-public-card" key={competition.id}><span className="mrit-icon-tile"><Trophy size={22} aria-hidden="true" /></span><h3>{competition.title}</h3><p>{competition.format === 'team' ? 'Team competition' : 'Individual competition'}</p>{competition.venue && <p>{competition.venue}</p>}{competition.mechanics && <details><summary>Competition Rules</summary><p className="mrit-policy-text">{competition.mechanics}</p></details>}{competition.available?<a className="mrit-button mrit-button--outline" href={`/register/competition?event=${competition.id}`}>Register for {competition.title}</a>:<p className="text-sm font-semibold">Registration unavailable</p>}</article>)}</div>}
                </div>
            </section>
            <section id="how" className="mrit-section mrit-section--tint">
                <div className="mrit-container">
                    <div className="mrit-section-heading"><h2>How it works</h2></div>
                    <div className="mrit-steps">{steps.map(({title, description, Icon}, index) => <article className="mrit-public-card" key={title}><span className="mrit-step-number">{index + 1}</span><Icon size={24} aria-hidden="true" className="mrit-step-icon" /><h3>{title}</h3><p>{description}</p></article>)}</div>
                </div>
            </section>
            <section id="services" className="mrit-section">
                <div className="mrit-container">
                    <div className="mrit-section-heading"><h2>Attendee services</h2></div>
                    <div className="mrit-feature-grid mrit-service-grid">
                        <article className="mrit-public-card"><span className="mrit-icon-tile"><Search size={23} aria-hidden="true"/></span><h3>Track registration</h3><p>Check your registration, attendance and certificate status.</p><a href="/track-registration" className="mrit-button mrit-button--outline">Track registration <ArrowRight size={16}/></a></article>
                        <article className="mrit-public-card"><span className="mrit-icon-tile"><ClipboardList size={23} aria-hidden="true"/></span><h3>Congress evaluation</h3><p>Attendees with recorded attendance can complete their feedback when evaluation is open.</p><a href="/evaluation" className="mrit-button mrit-button--outline">Open evaluation <ArrowRight size={16}/></a></article>
                        <article className="mrit-public-card"><span className="mrit-icon-tile"><FileCheck2 size={23} aria-hidden="true"/></span><h3>Certificate verification</h3><p>Check the authenticity of an issued certificate using its verification code.</p><a href="/certificate/verify" className="mrit-button mrit-button--outline">Verify certificate <ArrowRight size={16}/></a></article>
                    </div>
                </div>
            </section>
            <section className="mrit-section mrit-section--tint">
                <div className="mrit-container">
                    <article id="contact" className="mrit-public-card"><h2>Organizer contact</h2><div className="grid w-full gap-3 break-words"><p className="font-semibold">{organizerContact.organization}</p><p>Contact person: {organizerContact.person}</p><div className="flex flex-wrap gap-2"><a className="mrit-button mrit-button--outline" href={'tel:'+organizerContact.phone.replace(/[^0-9+]/g,'')}><Phone size={16} aria-hidden="true"/>{organizerContact.phone}</a><a className="mrit-button mrit-button--outline" href={'mailto:'+organizerContact.email}><Mail size={16} aria-hidden="true"/>{organizerContact.email}</a><a className="mrit-button mrit-button--outline" href={organizerContact.website} target="_blank" rel="noopener noreferrer"><ExternalLink size={16} aria-hidden="true"/>Official organizer page</a></div></div></article>
                </div>
            </section>
        </PublicLayout>
    );
}
