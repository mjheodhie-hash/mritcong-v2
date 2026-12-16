# Operations, installation, deployment and recovery

Audience: authorized technical maintainer. This is a safe runbook, not authorization to operate production. Retain the existing approved production configuration. All new changes, live email tests, restore actions or maintenance windows must be explicitly coordinated with the organizer.

## 1. Release and environment separation
| Environment | Purpose | Data and mail |
|---|---|---|
| Local development | Source editing and UI checks | Synthetic records only; fake/array mail |
| Isolated integration | Guarded runner, disposable worktree, local PostgreSQL 127.0.0.1:55432, mritcong_testing, mritcong_tester | Original empty 13-migration baseline temporarily upgraded to 26; restore verified; no operational configuration |
| Isolated staging/device acceptance | Manual workflow, concurrency, load, backup/restore drills | Synthetic data and fake/captured mail; no shared production DB/volume/key |
| Railway production | Authorized real congress operation | Existing Supabase PostgreSQL/private volume, Brevo with eligible actual recipients |

No synthetic production edition, fake participant, fake payment or fake invitation. Never connect tests to a hosted DB. Use the complete exact committed source, including safe .npmrc, templates and fixtures; exclude .env, vendor, node_modules, Git metadata, runtime storage, credentials and database dumps from handovers. A reconstructed archive is not authoritative.

## 2. Local development and isolated tests
Install Git, PHP 8.5 with required extensions including pdo_pgsql, gd, zip and Argon2id, Composer, Node/npm and local PostgreSQL. Keep locked dependency files, `.npmrc` ignore-scripts=true, and exact project branch; do not blindly run composer setup (it includes migration/key generation). In a deliberately separate local disposable dev worktree, review `.env.example` before creating an ignored local environment with separate key and test DB. Never copy the operational .env to a test.

The Phase 16 guarded installer is the proven reference for the full gate at the preceding commit; its old patch must **not** be reinstalled at Phase 16 HEAD. For a future runtime release, adapt its exact-base manifest and run:
1. Verify archive/checkpoint/clean branch; export exact committed source. Confirm no private environment files; verify 26 repository migrations, .npmrc and fixture inventory.
2. Use locked `composer install --no-scripts --no-interaction --prefer-dist` and `npm ci --include=dev --include=optional --ignore-scripts` in the isolated worktree.
3. Offline standalone checks, PHP lint and full Pest Unit suite. Configure tests only from tests/Integration/testing.env.example; use local tester password entered privately and random isolated APP_KEY; reject inherited production environment variables.
4. Before any schema change, direct read-only psql identity check to 127.0.0.1:55432 with DB mritcong_testing/user mritcong_tester, then tests/Integration/verify.php and schema.php check-legacy. Test runner safety/fixture isolation must pass. Compile and lint all Blade views.
5. Guarded schema.php upgrade-single-day then check; run Pest with phpunit.integration.xml, then schema check; always recover-single-day and check-legacy in finally, including failure. If recovery fails retain candidate and stop, do not improvise a reset.
6. Build, types:check, verify-record-list.mjs and verify-workflow-presentation.mjs; confirm public/build manifest. Only then stage exact candidate source. Tests use fake mail; do not repurpose test code for operational sending.

Phase 17 documentation only: verified unchanged application/migration/dependency/runtime paths and validated docs, diagram XML and patch hashes. Prior successful 284-case runtime record is carried forward; no runtime suite re-execution is implied.

## 3. Normal deployment (existing site)
1. Confirm clean source/expected revision, review staged paths and patch, git diff --cached --check, actual test results. Verify remote base with git fetch origin. Commit approved changes only.
2. Confirm Railway production service mritcong-v2 linked to intended repository/branch, no pending variable changes or competing deployments. Git push once triggers connected deployment; do not also run railway up.
3. Wait for new active deployment SUCCESS. Use previously verified PowerShell commands:

```powershell
railway deployment list --service mritcong-v2 --environment production --limit 5
railway status
railway logs --service mritcong-v2 --environment production --latest --deployment --lines 80

$base = "https://mritcong.up.railway.app"
foreach ($path in @("/up", "/", "/login")) {
    $response = Invoke-WebRequest -Uri "$base$path" -UseBasicParsing
    if ($response.StatusCode -ne 200) { throw "Hosted check failed: $path" }
    Write-Host "$path : HTTP $($response.StatusCode)"
}
git status -sb
git log -1 --oneline
git rev-parse HEAD
```

4. Verify normal preflight (26 migrations, existing verified admin, private references; counts can change with real activity), public enabled, scoped mail worker, intended active ID. Record exact commit and time. Redact logs before sharing. HTTP 200 does not prove role or workflow behavior.
5. No release migration or provider key change for docs-only release. No forced access disable. If failure, stop; review sanitized diagnostic and preserve prior successful deployment. Do not use an old container's health to certify replacement.

### Configuration inventory (not actual secret values)
| Item | Expected ongoing configuration |
|---|---|
| APP_ENV, APP_DEBUG, APP_URL | production, false, authorized HTTPS public URL |
| APP_KEY | existing protected value; never regenerate/print during ordinary release |
| DB_CONNECTION, DB_HOST, DB_PORT, DB_DATABASE, DB_SSLMODE | pgsql, authorized Supabase pooler, configured port/name, verify-full; preserve CA and credentials privately |
| DB_URL, MRITCONG_RELEASE_MIGRATION | absent/empty for source/documentation releases |
| HASH_DRIVER, SESSION_DRIVER, CACHE_STORE, SESSION_SECURE_COOKIE | argon2id, database, database, true |
| QUEUE_CONNECTION, DB_QUEUE_CONNECTION, DB_QUEUE_TABLE, DB_QUEUE_RETRY_AFTER | database, pgsql (or permitted default), jobs, 90; worker timeout shorter than retry |
| MAIL_MAILER, MAIL_FROM_NAME, MAIL_FROM_ADDRESS | array, organizer display name, active authorized sender |
| BREVO_API_KEY | existing authorized key, never printed |
| MRITCONG_MAIL_NOT_BEFORE | existing cutoff 2026-12-05T22:57:28Z, never move backward; do not change for new editions |
| MRITCONG_BREVO_DAILY_ATTEMPT_LIMIT | current 300 or lower authorized limit |
| MRITCONG_PUBLIC_ACCESS | true for ongoing public group access |
| MRITCONG_QA_RECIPIENTS | not needed for production; do not add/update it |
| Private volume | existing mritcong-v2-volume, storage/app/private; preserve data and ownership |

Do not expose environment variables, raw provider responses, participant emails, database connection strings, recovery credentials or private file paths/data. Generic array mailer is deliberate; dedicated Brevo transport selects authorized recipients derived from workflow.

## 4. Health, delivery and support diagnostics
Use `railway ssh --service mritcong-v2 --environment production` in Windows terminal. Only after Linux prompt, run from /var/www/html:

```sh
cd /var/www/html
setpriv --reuid=www-data --regid=www-data --init-groups -- env HOME=/var/www USER=www-data LOGNAME=www-data php deploy/preflight.php --configuration-only --expect-mail=enabled
setpriv --reuid=www-data --regid=www-data --init-groups -- env HOME=/var/www USER=www-data LOGNAME=www-data php deploy/verify-brevo-sender.php --read-only
pgrep -f '[p]hp artisan queue:work database --queue=mritcong-mail'
exit
```

These checks validate config/sender/process, not actual inbox receipt. Sender check makes one read-only provider call, no message. Review only redacted outcomes, not raw env or API response. Do not run Linux commands in PowerShell unless connected to Linux shell. Use existing [deployment guide](../DEPLOYMENT.md) for details. Phase 16 startup output confirms worker/config, not provider authorization on that new deployment.

Read-only counts in correct database (authorized Supabase SQL Editor):

```sql
BEGIN READ ONLY;
SELECT count(*) AS applied_migrations FROM public.migrations;
SELECT count(*) AS active_verified_administrators
FROM public.users WHERE account_type='super_admin' AND is_active AND email_verified_at IS NOT NULL;
SELECT count(*) AS dedicated_jobs FROM public.jobs WHERE queue='mritcong-mail';
SELECT status, count(*) AS messages FROM public.email_messages
GROUP BY status ORDER BY status;
ROLLBACK;
```

Do not paste actual mail payloads or queued job content. Pending/sending/retry/uncertain need review; accepted means provider accepted, not delivered. Do not drain all queues, delete jobs, manually replay uncertain or move cutoff. The recovery commands mritcong:delivery:recover and mritcong:invitations:recover default to preview; confirm exact scope/incident/private authorization before any --apply, never apply just to test. For a genuine authorized recover-password incident use mritcong:admin:recover-password with expected DB user/name verified privately; requires interactive identity/reason/confirmation, preserves identity and revokes sessions. Do not bypass MFA or create a second administrator.

## 5. Backups, restore rehearsal and rollback
**No production backup or restore was executed in Phase 17.** Phase 18 must obtain owner authorization and record actual backup evidence. No secrets or real data in the documentation package.

### Backup checklist
- Identify exact active commit/deployment, DB project/connection and volume mount; confirm owner permission and scope. Establish a maintenance window or consistent snapshot procedure, coordinate writes and queued jobs so DB and file references correspond. Preserve APP_KEY/relevant credentials separately in approved secret storage, not in the archive.
- Database: use authorized provider backup/export capability or compatible pg_dump over verified TLS with credentials entered privately. Confirm access to required application schema, data, functions, constraints and migration history; check any provider-managed objects or grants need separate coverage. A partial table export is not a complete backup.
- Example of an authorized **local** backup client command, only with a separately configured and verified private PostgreSQL service alias and existing encrypted backup destination. Confirm connection identity through a read-only query first. Never embed the real URL/password in a command or chat.
```powershell
# Run only after administrator verifies the intended source and storage.
pg_dump --dbname="service=mritcong_authorized_backup" --format=custom --file="D:\PrivateBackups\mritcong-approved.dump"
if ($LASTEXITCODE -ne 0) { throw "Backup failed." }
pg_restore --list "D:\PrivateBackups\mritcong-approved.dump"
if ($LASTEXITCODE -ne 0) { throw "Backup inventory failed." }
Get-FileHash "D:\PrivateBackups\mritcong-approved.dump" -Algorithm SHA256
```
  This example is not a complete Supabase disaster-recovery prescription. The connection alias and destination are placeholders requiring private setup; determine appropriate privileges and scope before executing. Inventory/listing confirms readability, not recoverability.
- Private volume: authorized SSH/storage export of storage/app/private only; preserve relative paths, content, permissions and file manifest/hash; use approved encrypted transfer and storage. Never add to Git/Library/chat or expose public links. Verify expected private references, not just file count.
- Record timestamp, source commit, migration ledger/count, relevant table counts, backup size/hash, volume manifest hash, responsible person and restricted storage location. Store keys separately; verify retention/access policy and restore point age. Do not purge original until replacement validated.

### Recovery rehearsal (isolated, offline, authorized)
1. Prepare separate EMPTY local or dedicated recovery DB and separate volume; verify host/address/db/user and no production connectivity or operational mail credentials. For real backup rehearsal restrict access and disable all outgoing mail; do not use shared staging. Prefer synthetic backup for development practice.
2. Restore using a compatible client to the isolated destination only; do not use --clean, DROP, or unrestricted destructive commands against a live service. Recreate needed grants/roles deliberately and inspect errors. Restore matching private files preserving paths; verify hashes.
3. Verify migration parity, record counts, relations, private-file existence, known authorized account and privacy/version history. Where decryption is necessary use protected matching key under authorized controlled storage; do not regenerate production key. Review recovery access and terminate sessions according to policy before any official switch.
4. Run read-only preflight and isolated functional checks for file access, report counts and restore consistency. Record elapsed time (actual recovery time), recovery point date and differences; stop if missing objects, unreadable files or integrity mismatches.
5. Obtain explicit approval before any operational restoration or cutover. Create verified backups of current state first; restore into replacement environment and validate before switching. Never overwrite production as a drill. Ensure mail scope/cutoff/deduplication and queued messages are reconciled before enabling workers.

### Incident/rollback decision
Docs-only/source-only regression: keep or restore previously successful compatible deployment through Railway deployment controls, coordinate branch and configuration; verify affected active ID and health again. Never rollback DB or migration ledger for this documentation release. Schema/data incident: stop unsafe writes, obtain owner approval, preserve evidence, assess restore point and data-loss consequence, isolate and validate backup before recovery. Do not delete real registrations or issue duplicate confirmations. Record incident action, actor, reason, time, outcome and follow-up.

See [Phase 18 acceptance](PHASE18-ACCEPTANCE.md) for required backup/restore evidence.
