import { BookOpen, CheckCircle2, FileSpreadsheet } from 'lucide-react';
import { useState } from 'react';
import {
    Dialog, DialogClose, DialogContent, DialogDescription,
    DialogHeader, DialogTitle, DialogTrigger,
} from '@/components/ui/dialog';
import guide from '@/lib/bulk-roster-guide.json';

const columnRules = [
    ['Required for everyone', 'Full name as it should appear in the record.', 'Juan Dela Cruz'],
    ['Required for everyone', 'Each attendee needs their own active, accessible email. Do not repeat an email within the roster or use an email already registered as an attendee.', 'juan@example.invalid'],
    ['Required for everyone', 'Use only one of these four roles; capital or lowercase letters are both accepted.', 'Student, Faculty, Professional, Other'],
    ['Required for everyone', 'Use your active mobile number, preferably 11 digits starting with 09. Format the cell as Text in Excel before typing to preserve the initial zero.', '09123456789'],
    ['Optional for everyone', 'Free text, up to 32 characters. No fixed list or capitalization rule. Leave blank if not applicable.', 'College, Undergraduate, Senior High School'],
    ['Optional for everyone', 'Free text, up to 255 characters. Enter your actual program or strand, or leave blank.', 'BS Information Technology, STEM, ABM'],
    ['Optional for everyone', 'Free text, up to 32 characters. No matching rule with education level. Leave blank if not applicable.', '1st Year, Grade 11, Fourth Year'],
    ['Required if role is Other', 'Describe the role. Otherwise leave this blank unless additional role details apply.', 'School administrative staff'],
];

export default function BulkRosterGuide({ min, max, reviewed, onReviewed }: {
    min: number;
    max: number;
    reviewed: boolean;
    onReviewed: () => void;
}) {
    const [example, setExample] = useState(0);
    const row = guide.examples[example];
    return (
        <Dialog>
            <DialogTrigger asChild>
                <button type="button" className="mrit-button mrit-button--outline">
                    <BookOpen size={18} aria-hidden="true"/>
                    Open roster guide
                    {reviewed && <CheckCircle2 size={16} aria-hidden="true"/>}
                </button>
            </DialogTrigger>
            <DialogContent className="mrit-task-dialog mrit-roster-guide-dialog sm:max-w-3xl">
                <DialogHeader className="text-left">
                    <DialogTitle className="flex items-center gap-2">
                        <span className="grid size-9 shrink-0 place-items-center rounded-lg bg-accent"><FileSpreadsheet size={20} aria-hidden="true"/></span>
                        How to fill in your bulk roster
                    </DialogTitle>
                    <DialogDescription>Use these exact column headings and accepted values before uploading your completed spreadsheet.</DialogDescription>
                </DialogHeader>
                <div className="space-y-5 text-sm">
                    <section className="rounded-lg border bg-card p-3">
                        <h3 className="font-semibold">Before you start</h3>
                        <ul className="mt-2 list-disc space-y-1 pl-5">
                            <li>Use the current Excel or CSV template. Keep the original eight headers in order; enter one attendee per row.</li>
                            <li>Include {min}–{max} attendees. Include the representative only if they will attend.</li>
                            <li>For Excel, use the Participants sheet. Do not add formulas, macros, external links, miscellaneous hyperlinks or other active content.</li>
                            <li>Upload CSV, TSV, tab-delimited TXT, XLSX or ODS (maximum 1 MB, subject to congress settings).</li>
                            <li>Leave cells empty when they do not apply. Do not type N/A, a dash or the words “Leave blank”. The examples below are for reference only; enter the attendees' own details.</li>
                            <li>Each attendee must have a unique email they can access for personal verification. The representative may use the same representative email for a different roster.</li>
                        </ul>
                    </section>
                    <section aria-labelledby="roster-columns-title">
                        <h3 id="roster-columns-title" className="font-semibold">Column guide</h3>
                        <div className="mrit-guide-columns mt-2">
                            {guide.headers.map((header, i) => (
                                <div key={header} className="min-w-0 rounded-lg border bg-card p-3">
                                    <h4 className="break-words text-sm font-semibold">{String.fromCharCode(65+i)}. {header}</h4>
                                    <p className="mt-1 text-xs font-semibold text-primary">{columnRules[i][0]}</p>
                                    <p className="mt-1 text-sm">{columnRules[i][1]}</p>
                                    <p className="mt-2 break-words text-sm text-muted-foreground"><strong>Example:</strong> {columnRules[i][2]}</p>
                                </div>
                            ))}
                        </div>
                    </section>
                    <section aria-labelledby="roster-education-title">
                        <h3 id="roster-education-title" className="font-semibold">Optional education information</h3>
                        <p className="mt-1 text-muted-foreground">These three fields are for reporting only. Enter any of them in your own words, or leave all three blank. Capitalization and matching combinations are not required. Consistent spelling helps keep reports organized.</p>
                        <div className="mt-2 divide-y rounded-lg border">
                            {guide.education.map((item,i) => (
                                <div key={i} className="mrit-guide-education p-3">
                                    <span className="break-words font-medium">{item.level||'Leave blank'}</span>
                                    <div><span className="font-medium">Program / strand: </span>{item.program||'Leave blank'}<br/><span className="font-medium">Year: </span>{item.year||'Leave blank'}</div>
                                </div>
                            ))}
                        </div>
                    </section>
                    <section aria-labelledby="roster-example-title">
                        <h3 id="roster-example-title" className="font-semibold">Complete example by role</h3>
                        <div role="group" aria-label="Example attendee role" className="mt-2 flex flex-wrap gap-2">
                            {guide.examples.map((item, i) => <button key={item[2]} type="button" aria-pressed={example===i} className={example===i?'mrit-button mrit-button--primary':'mrit-button mrit-button--outline'} onClick={()=>setExample(i)}>{item[2]}</button>)}
                        </div>
                        <dl className="mrit-roster-example" aria-live="polite">
                            {guide.headers.map((header, i) => <div key={header}><dt className="text-muted-foreground">{header}</dt><dd className="min-w-0 whitespace-normal break-words">{row[i] || <em>Leave blank</em>}</dd></div>)}
                        </dl>
                    </section>
                    <section className="rounded-lg border p-3">
                        <h3 className="font-semibold">If the upload is invalid</h3>
                        <p className="mt-1">Read the validation message and correct the indicated row or column in the original spreadsheet. Check for missing details, duplicate or already-registered attendee emails, overlong optional values, leading zeroes and unsupported file content. Save the corrected file and choose it again. The system validates the roster before you can review and submit.</p>
                    </section>
                </div>
                <DialogClose asChild>
                    <button type="button" onClick={onReviewed} className="mrit-button mrit-button--primary w-full sm:w-auto sm:justify-self-end">Continue to upload</button>
                </DialogClose>
            </DialogContent>
        </Dialog>
    );
}
