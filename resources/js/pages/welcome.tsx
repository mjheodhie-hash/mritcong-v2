import TaskDialog from '@/components/task-dialog';
import { Head } from '@inertiajs/react';
import { ArrowRight, CalendarDays, ClipboardList, GraduationCap, Info, Mail, Phone, ExternalLink, ScanLine, Trophy, UserRound, UsersRound } from 'lucide-react';
import PublicLayout from '@/layouts/public-layout';

type Edition = { number: number; year: number; title: string; theme: string | null; is_qa: boolean; description: string | null; host: string | null; venue: string | null; venue_address: string | null; congress_date: string | null; legacy_date_range: {start_date: string | null; end_date: string | null} | null; status: 'published' | 'archived' };
type RegistrationState = { state: 'archived' | 'closed' | 'not_configured' | 'scheduled' | 'configured_open'; opens_at: string | null; closes_at: string | null };
type Competition = { id:number; available:boolean; title: string; format: string; mechanics: string | null; venue: string | null };
type Props = { edition: Edition | null; registration: Record<'individual' | 'bulk' | 'competition', RegistrationState>; competitions: Competition[]; individualAvailable: boolean; bannerUrl: string | null; organizers: string[]; organizerContact: {organization:string;person:string;phone:string;email:string;website:string} };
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

export default function Welcome({ edition, registration, competitions, individualAvailable, bannerUrl, organizers, organizerContact }: Props) {
    return (
        <PublicLayout>
            <Head title="Home" />
            <section id="home" className="mrit-hero">
                <div className="mrit-container mrit-hero-grid">
                    <div>
                        <span className="mrit-eyebrow mrit-hero-pill">{edition ? (edition.is_qa ? 'Authorized testing only' : edition.status === 'archived' ? 'Past Congress' : 'Current Congress') : 'MIMAROPA Regional IT Congress'}</span>
                        <h1 className={edition ? "mrit-edition-title" : undefined}>{edition ? edition.title : <>Learn. Compete. <em>Connect.</em></>}</h1>
                        <p className="mrit-lead">{edition?.theme || 'Your central platform for congress information, participant registration, competitions, attendance and evaluation.'}</p>
                        {edition && <div className="mrit-edition-meta"><span><CalendarDays size={18} aria-hidden="true" />{edition.congress_date ? 'Congress date: ' + dateLabel(edition.congress_date) : edition.legacy_date_range ? `Recorded dates: ${edition.legacy_date_range.start_date ? dateLabel(edition.legacy_date_range.start_date) : 'Unknown'} – ${edition.legacy_date_range.end_date ? dateLabel(edition.legacy_date_range.end_date) : 'Unknown'} (official date unconfirmed)` : 'Date not published'}</span>{edition.venue && <span>{edition.venue}</span>}{edition.host && <span>{edition.host}</span>}</div>}
                        <div className="mrit-actions">
                            <TaskDialog title="Choose how to register" description="Select the option that fits you. You will see the requirements before submitting." trigger={<button type="button" className="mrit-button mrit-button--primary">Register <ArrowRight size={18}/></button>}>{(['individual','bulk'] as const).map(k=><a key={k} className="mrit-choice-link" href={'/register/'+k}><strong>{k==='individual'?'Individual registration':'Bulk registration'}</strong><small>{registrationLabel(registration[k])}</small><ArrowRight size={16}/></a>)}</TaskDialog><a href="/track-registration" className="mrit-button mrit-button--outline">Track registration</a>
                            <a href="#about" className="mrit-button mrit-button--outline">Explore the congress</a>
                        </div>
                        <p className="mrit-availability"><Info size={17} aria-hidden="true" /> {edition?.status === 'archived' ? 'This congress has concluded. No upcoming congress is currently published.' : 'Check Registration Options for current availability.'}</p>
                    </div>
                    <div className="mrit-hero-art" aria-hidden="true">
                        <span className="mrit-orbit mrit-orbit--outer" />
                        <span className="mrit-orbit mrit-orbit--inner" />
                        <span className="mrit-art-leaf mrit-art-leaf--one" />
                        <span className="mrit-art-leaf mrit-art-leaf--two" />
                        <div className="mrit-hero-mark"><img src="/brand/current/logo" alt="" width={1254} height={1254} fetchPriority="high" /></div>
                    </div>
                </div>
            </section>
            {bannerUrl && <div className="mrit-container py-5"><img src={bannerUrl} alt="Congress banner" className="mx-auto max-h-[36rem] w-full rounded-xl object-contain" /></div>}
            <section id="about" className="mrit-section">
                <div className="mrit-container">
                    <div className="mrit-section-heading">
                        <span className="mrit-eyebrow">About the congress</span>
                        <h2>A shared space for technology and collaboration</h2>
                        <p>{edition?.description || 'MRITCONG supports the regional congress experience for students, educators, institutions, participants and authorized organizers.'}</p>{edition?.venue_address && <p>{edition.venue_address}</p>}{organizers.length > 0 && <div className="mt-4"><h3 className="font-semibold">Organizing organizations</h3><ul className="list-disc pl-5">{organizers.map(name=><li key={name}>{name}</li>)}</ul></div>}
                    </div>
                    <div className="mrit-feature-grid">
                        <article className="mrit-public-card"><span className="mrit-icon-tile"><UsersRound size={22} aria-hidden="true" /></span><h3>Participant registration</h3><p>Individual and Bulk Registration, subject to the official congress requirements.</p></article>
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
                        <p>{competitions.length ? 'Only confirmed congress attendees may register for competitions. Wait for your congress registration confirmation email before applying. Competition fees and rosters are reviewed separately.' : 'No competition information has been published for this congress.'}</p>
                    </div>
                    {competitions.length > 0 && <div className="mrit-feature-grid mrit-competition-list">{competitions.map(competition => <article className="mrit-public-card" key={competition.id}><span className="mrit-icon-tile"><Trophy size={22} aria-hidden="true" /></span><h3>{competition.title}</h3><p>{competition.format === 'team' ? 'Team competition' : 'Individual competition'}</p>{competition.venue && <p>{competition.venue}</p>}{competition.mechanics && <details><summary>Competition Rules</summary><p className="mrit-policy-text">{competition.mechanics}</p></details>}{competition.available?<a className="mrit-button mrit-button--outline" href={`/register/competition?event=${competition.id}`}>Register for {competition.title}</a>:<p className="text-sm font-semibold">Registration unavailable</p>}</article>)}</div>}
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
                    <div className="mrit-section-heading"><span className="mrit-eyebrow">Registration</span><h2>How would you like to register?</h2><p>Choose how you want to register. Availability depends on the current congress.</p></div>
                    <div id="participant-registration" className="mrit-feature-grid">
                        {([{id:'individual-registration',title:'Individual Registration',description:'Register yourself for the congress.',kind:'individual',Icon:UserRound},{id:'bulk-registration',title:'Bulk Registration',description:'Register multiple participants as a group representative.',kind:'bulk',Icon:UsersRound}] as const).map(({id,title,description,kind,Icon}) => <article key={id} id={id} className="mrit-public-card" tabIndex={-1}><span className="mrit-icon-tile"><Icon size={24} aria-hidden="true" /></span><h3>{title}</h3><p>{description}</p><RegistrationInfo title="Registration Status" state={registration[kind]} />{kind === "individual" && <p className="text-sm font-semibold">{individualAvailable ? "Online registration is available." : "Online registration is currently unavailable."}</p>}{kind === "individual" ? <a className="mrit-button mrit-button--outline" href="/register/individual">View Individual Registration</a> : <a className="mrit-button mrit-button--outline" href="/register/bulk">View Bulk Registration</a>}</article>)}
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
