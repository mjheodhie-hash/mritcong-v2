// Source contracts for the final presentation and date-editing candidate.
// This does not replace PHP integration, TypeScript compilation or real-browser acceptance.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
const read = p => readFileSync(new URL('../'+p,import.meta.url),'utf8');
const page = read('resources/js/pages/welcome.tsx');
const home = read('resources/js/components/homepage.tsx');
const preview = read('resources/js/components/homepage-preview.tsx');
const editor = read('resources/js/pages/admin/system-customization.tsx');
const controller = read('app/Http/Controllers/Admin/CongressEditionController.php');
const css = read('resources/css/app.css');
const checks = [
 ['same homepage component', home.includes('export function Homepage') && page.includes('<Homepage {...props}') && page.includes('@/components/homepage') && preview.includes('@/components/homepage') && !preview.includes('@/pages/welcome') && !editor.includes('@/pages/welcome') && preview.includes('<Homepage {...homepage}')],
 ['scrollable sandbox preview', preview.includes('sandbox="allow-same-origin"') && preview.includes('createPortal(') && preview.includes("width:device==='desktop'?1280:390") && css.includes('.mrit-preview-scroll')],
 ['preview shares public projection', read('app/Http/Controllers/Admin/SystemCustomizationController.php').includes('$homepage->pageData(') && read('app/Http/Controllers/PublicHomeController.php').includes('$this->pageData($this->publicEdition())')],
 ['live appearance uses palette and media', editor.includes('<HomepagePreview') && editor.includes('colors={c}') && editor.includes('bannerUrl:brandBanner') && !editor.includes('Colors are readable.')],
 ['public attendee service links', ['/track-registration','/evaluation','/certificate/verify'].every(link=>home.includes('href:'+JSON.stringify(link)) || home.includes("href:'"+link+"'") || home.includes('href="'+link+'"'))],
 ['one institution input', !read('resources/js/components/institution-combobox.tsx').includes('Find your school or institution')],
 ['full-row hover and keyboard focus', css.includes('tbody tr:hover > :is(th,td)') && css.includes('tbody tr:focus-within > :is(th,td)') && css.includes('tbody tr:is(:hover,:focus-within)>:is(th,td):first-child')],
 ['motion and reduced-motion', css.includes('transform:translateY(-1px)') && css.includes('prefers-reduced-motion:reduce')],
 ['shared modal icon and field details', read('resources/js/components/task-dialog.tsx').includes('mrit-dialog-icon') && read('resources/js/pages/admin/attendee-status.tsx').includes('mrit-detail-list')],
 ['admin-only route', read('routes/congress-editions.php').includes("Route::patch('/{edition}/details'") && read('routes/congress-editions.php').includes('can:mritcong.admin')],
 ['locked date edit and historical integrity', controller.includes('public function updateDetails') && controller.includes('$this->lockAdmin($request)') && !controller.includes("The date cannot change after attendance") && controller.includes("Existing attendance timestamps") && controller.includes('edition.rescheduled')],
 ['tracking progress and agreement', read('resources/views/public/registration-tracking.blade.php').includes('mrit-service-progress') && read('resources/views/public/registration-tracking.blade.php').includes('tracking-continue')],
 ['all guest service headers', ['bulk-member-verification','certificate-verify','competition-registration','evaluation-group','evaluation','registration-email','registration-tracking'].every(f=>read('resources/views/public/'+f+'.blade.php').includes('shared.public-service-header'))],
 ['row browser verification', read('scripts/verify-responsive-layout.mjs').includes('assert(result.fullRow') && read('tests/Browser/registration-layout.html').includes('fixture-row-highlight')],
];
for (const [label,condition] of checks) { assert.ok(condition,label); console.log('PASS: '+label); }
console.log('Phase 29 presentation source contracts: '+checks.length+' passed. Runtime and manual verification remain required.');
