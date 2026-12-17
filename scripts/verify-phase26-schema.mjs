// Static contract; not a substitute for the isolated PostgreSQL migration tests.
import assert from 'node:assert/strict';
import {readFileSync,readdirSync,existsSync} from 'node:fs';
import {createHash} from 'node:crypto';
const root=new URL('../',import.meta.url);
const read=p=>readFileSync(new URL(p,root),'utf8');
const dir=p=>readdirSync(new URL(p,root),{withFileTypes:true});
const m='database/migrations/2026_12_18_000000_consolidate_retired_tables.php';
const ddl=read(m);
const oldFiles=dir('database/migrations/').filter(x=>x.isFile()&&x.name.endsWith('.php')).map(x=>x.name);
assert.equal(oldFiles.length,30);
const inventory=new Set(['migrations']);
for(const f of oldFiles.filter(f=>!f.startsWith('2026_12_18'))) {
 for(const match of read('database/migrations/'+f).matchAll(/Schema::create\('([a-z_]+)'|CREATE TABLE public\.([a-z_]+)/g))inventory.add(match[1]||match[2]);
}
inventory.delete('snack_claims');
assert.equal(inventory.size,59);
const retired=['competition_attendee_identities','email_attachments','job_batches','evaluation_access_extensions'];
for(const t of retired) { assert.match(ddl,new RegExp('DROP TABLE public\\.'+t+';')); inventory.delete(t); }
assert.equal(inventory.size,55);
assert.doesNotMatch(ddl,/DROP TABLE[^;]+CASCADE/i);
const documented=[...read('docs/development/phase26/TABLE-INVENTORY.md').matchAll(/^\| `([a-z_]+)` \|/gm)].map(x=>x[1]);
assert.deepEqual(documented.sort(),[...inventory].sort());
const ddlNeedles=['Retired evaluation extensions have records','DROP COLUMN evaluation_access_extension_id','DROP COLUMN entry_capacity','competition.entry_limit_retired','legacy_competition_identity_id=ci.id','legacy_competition_code=ci.attendee_code','identity_linked_at=ci.issued_at','Competition identity preservation check failed','Retired infrastructure has records','Issued competition identity cannot be modified','Legacy competition codes are not issued to new members','Competition identity history exists','REFERENCES public.attendee_identities(id) ON DELETE RESTRICT'];
for(const n of ddlNeedles)assert.ok(ddl.includes(n),n);
function walk(p) {
 return dir(p).flatMap(d=>d.isDirectory()?walk(p+d.name+'/'):[p+d.name]);
}
for(const f of [...walk('app/'),...walk('routes/')].filter(x=>x.endsWith('.php'))) {
 const code=read(f);
 assert.doesNotMatch(code,/\b(competition_attendee_identities|email_attachments|EmailAttachment|job_batches|EvaluationAccessExtension|evaluation_access_extensions|evaluation_access_extension_id|entry_capacity|Batchable)\b|Bus::batch\(/,f);
}
assert.equal(existsSync(new URL('app/Models/EmailAttachment.php',root)),false);
assert.equal(existsSync(new URL('app/Models/EvaluationAccessExtension.php',root)),false);
assert.doesNotMatch(read('resources/js/pages/admin/competitions.tsx'),/entry_capacity/);
// Look at every active demo SQL file, excluding string literals (catalog guards
// legitimately name retired objects) and the intentionally unchanged legacy fixture.
for (const f of dir('database/demo/').filter(x=>x.isFile()&&x.name.endsWith('.sql'))) {
 const sql=read('database/demo/'+f.name).replace(/'(?:''|[^'])*'/g,"''");
 assert.doesNotMatch(sql,/\b(competition_attendee_identities|email_attachments|job_batches|evaluation_access_extensions|evaluation_access_extension_id|entry_capacity)\b/i,f.name);
}
const seed=read('database/demo/seed-dashboard.sql');
assert.ok(seed.includes("to_regclass('public.evaluation_access_extensions') IS NOT NULL"));
assert.ok(seed.includes("column_name='entry_capacity'"));
assert.ok(seed.includes("column_name='evaluation_access_extension_id'"));

assert.ok(read('tests/Integration/verify-dashboard-seed.php').includes('Populated evaluation extension was not protected.'));
assert.ok(read('tests/Integration/verify-dashboard-seed.php').includes('Previous entry limit was not preserved in audit evidence.'));
assert.ok(read('app/Http/Controllers/CompetitionController.php').includes("leftJoin('attendee_identities as ai','ai.id','=','cm.attendee_identity_id')"));
assert.ok(read('app/Http/Controllers/RegistrationTrackingController.php').includes("where('m.legacy_competition_code',$reference)"));
assert.ok(read('app/Jobs/SendCongressDelivery.php').includes('attachData('));
assert.ok(read('deploy/release-migrations.php').includes('[28,29,30]'));
assert.ok(read('deploy/start.sh').includes('apply-30-after-backup|apply-30-without-backup'));
const fixture=read('tests/Integration/fixtures/phase26/legacy-dashboard.sql');
assert.equal(createHash('sha256').update(fixture).digest('hex'),'f2c40aebdb6121fa023f8766c7d32692e8b4a185d0dfdf73504a000b9a41c54f');
assert.ok(read('tests/Integration/verify-dashboard-seed.php').includes('Legacy identity ID/code/FK/issue timestamp changed.'));
console.log('Phase 26 static schema contracts passed: 30 ledger entries, 59 → 55 tables, exact inventory, no active retired-table access, link/legacy safeguards and historical fixture integrity. Runtime PostgreSQL and PHP tests still required.');
