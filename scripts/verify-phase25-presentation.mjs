import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
const file=p=>readFileSync(new URL('../'+p,import.meta.url),'utf8');
const page=p=>file('resources/js/pages/admin/'+p+'.tsx');
assert.doesNotMatch(page('edition-settings'),/Appearance &amp; Email defaults/);
assert.doesNotMatch(page('certificates'),/Preview published artwork/);
assert.doesNotMatch(page('edition-program'),/>Directory status</);
assert.doesNotMatch(page('competitions'),/Entry capacity \(optional\)|Roster change history|Version \{v.version\}/);
assert.doesNotMatch(page('registration-review'),/>History<|>Revision \{m.revision_number\}/);
assert.doesNotMatch(page('attendee-status'),/<AttendeeHistory/);
assert.doesNotMatch(page('participant-privacy'),/Version history \(read-only\)/);
assert.match(page('registration-review'),/r.attendee_code\?\?/);
assert.match(page('system-customization'),/semanticPalette\(hue,saturation,lightness,mode\)/);
assert.match(file('resources/css/mritcong-public.css'),/#participant-registration\s*\{\s*grid-template-columns:repeat\(2/);
assert.match(file('resources/js/pages/dashboard.tsx'),/Dashboard views/);
assert.match(file('resources/js/pages/dashboard.tsx'),/hidden=\{section!=='competition'\}/);
assert.match(file('resources/views/public/registration-email.blade.php'),/shared.registration-progress/);
assert.match(file('resources/views/public/competition-registration.blade.php'),/name="public_agreement"/);
assert.match(file('resources/js/pages/public/bulk-registration.tsx'),/description=\{internal\?undefined:/);
// Blade's directive tokenizer uses a non-word-boundary before @. An adjacent
// directive after a word (e.g. @endif@if) may be ignored by the compiler.
// Check all modified/new Blade files, not just the failing competition page.
const bladeViews=[
 'resources/views/public/bulk-member-verification.blade.php',
 'resources/views/public/competition-registration.blade.php',
 'resources/views/public/registration-email.blade.php',
 'resources/views/public/registration-tracking.blade.php',
 'resources/views/shared/registration-progress.blade.php',
];
for (const view of bladeViews) {
 assert.doesNotMatch(file(view),/\w@(?:if|else|endif|elseif|foreach|endforeach|include|php|csrf|checked|required|selected|json|isset|endisset|unless|endunless)\b/,view+' has an unseparated Blade directive');
}
// Keep the current roster and its stored before-image separate; one shared
// frontend live-roster contract avoids conflicting intersection array types.
assert.match(file('resources/js/components/competition-amendment.tsx'),/type RosterMember = Member & \{congress_attendee_id:string\|null\}/);
assert.match(file('resources/js/components/competition-amendment.tsx'),/roster_members:RosterMember\[\]/);
assert.doesNotMatch(page('competitions'),/roster_members:\{/);
console.log('Phase 25 presentation source contracts: 23 checks passed (including five Blade separator and three roster type checks). Compiled-view PHP lint, TypeScript and browser acceptance remain required.');
