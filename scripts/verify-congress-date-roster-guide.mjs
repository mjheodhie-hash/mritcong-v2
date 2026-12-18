// Source contracts for the shared homepage and pre-upload guide.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
const read = p => readFileSync(new URL('../'+p,import.meta.url),'utf8');
const home = read('resources/js/components/homepage.tsx');
const preview = read('resources/js/components/homepage-preview.tsx');
const page = read('resources/js/pages/public/bulk-registration.tsx');
const modal = read('resources/js/components/bulk-roster-guide.tsx');
const css = read('resources/css/mritcong-public.css');
const data = JSON.parse(read('resources/js/lib/bulk-roster-guide.json'));
const hero = home.slice(home.indexOf('<section id="home"'),home.indexOf('<section id="about"'));
const meta = hero.match(/<div className="mrit-edition-meta".*?<\/div>/s)?.[0];
assert(meta?.includes('edition.host') && meta.includes('edition.venue') && !meta.includes('congress_date'));
assert(hero.indexOf('mrit-edition-meta')>hero.indexOf('</h1>') && hero.indexOf('mrit-edition-meta')<hero.indexOf('mrit-lead'));
assert.match(hero,/<time dateTime=\{edition.congress_date\}>\{dateLabel\(edition.congress_date\)\}/);
assert.doesNotMatch(hero,/MIMAROPA Regional IT Congress/);
assert.match(hero,/mrit-hero-venue.*edition\.venue_address/);
assert.match(preview,/@\/components\/homepage/);
assert(page.includes('<BulkRosterGuide') && page.indexOf('<BulkRosterGuide') < page.indexOf('Upload completed roster'));
assert(page.includes('disabled={busy||!guideReviewed}') && page.includes('if(!guideReviewed)return'));
assert(page.includes('onReviewed={()=>setGuideReviewed(true)}'));
assert(modal.includes('<DialogTrigger asChild>') && modal.includes('<DialogClose asChild>') && modal.includes('onClick={onReviewed}') && modal.includes('Continue to upload'));
assert(modal.includes('guide.headers.map') && modal.includes('guide.examples.map') && modal.includes('guide.education.map'));
assert.match(modal,/Optional for everyone/);
assert.match(modal,/Capitalization and matching combinations are not required/);
const form = read('resources/js/pages/public/individual-registration.tsx');
const correction = read('resources/js/pages/admin/attendee-status.tsx');
const replacement = read('resources/js/pages/admin/registration-review.tsx');
for (const text of [form,correction,replacement]) {
 for (const title of ['Education level (optional)','Program / Strand (optional)','Year level (optional)']) assert(text.includes(title));
}
assert(!form.includes('required label="Education level"') && !form.includes('required label="Year level"'));
assert(read('resources/js/components/attendee-analytics.tsx').includes('items:data.options.levels'));
assert(read('resources/js/pages/admin/congress-report.tsx').includes("academic('education')"));
assert.deepEqual(data.examples.map(row=>row[2]),['Student','Faculty','Professional','Other']);
assert(data.headers.length===8 && data.examples.every(row=>row.length===8));
assert(css.includes('mrit-guide-columns,.mrit-guide-education {grid-template-columns:minmax(0,1fr)'));
console.log('PASS: shared date pill, venue and host directly below title, optional education fields, guide-before-upload and responsive column layout.');
