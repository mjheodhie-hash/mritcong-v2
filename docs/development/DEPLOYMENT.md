# Railway deployment and email runbook

## Safety and configuration

Preserve APP_KEY, verified Supabase session pooler and TLS settings, private storage volume and restricted access credentials. `DB_URL` and `MRITCONG_RELEASE_MIGRATION` must be absent/empty. No migrations for Phase 13. `MRITCONG_PUBLIC_ACCESS=true` is the current user-confirmed production setting; preserve it. Review all staged Railway changes and verify production service/branch. Keep generic `MAIL_MAILER=array`, `QUEUE_CONNECTION=database`, `DB_QUEUE_CONNECTION=pgsql` (or absent), `DB_QUEUE_TABLE=jobs`, `DB_QUEUE_RETRY_AFTER=90`, `HASH_DRIVER=argon2id`, `SESSION_DRIVER=database`, `CACHE_STORE=database`. Use the existing authorized Brevo key and sender; `MRITCONG_MAIL_NOT_BEFORE=2026-12-05T22:57:28Z`, daily limit 300 or lower. Do not move cutoff backwards or share secrets. Both variables absent means disabled; one missing means startup blocked. No separate production delivery/invitation toggles. No manual recipient allowlist, including `MRITCONG_QA_RECIPIENTS`, is required at launch or for new editions/personnel/participants.

Review pending eligible outbox/jobs privately before activating email. Activation starts the dedicated worker and may process already queued eligible messages newer than the cutoff. No manual retry, drain or queue clearing. If there is a backlog or uncertainty, keep mail disabled and resolve first. Keep the previous successful deployment available. After installer reports MAIN SOURCE INSTALLED, commit reviewed staged changes. Use exact commit `git archive` for release (not the shared sanitized archive). Deploy the verified revision only after confirming the staged configuration is intended. Railway requires reviewing and deploying its staged changes to apply them (https://docs.railway.com/deployments/staged-changes). Do not assume a CLI source upload also applies a staged changeset. Coordinate the actual connected GitHub branch, commit, auto-deploy setting and staged configuration before initiating a replacement; avoid simultaneous GitHub and CLI releases. If a source-only deployment is necessary first, keep mail disabled until the exact Phase 12 source is verified, then apply the reviewed mail configuration in a separate controlled activation. Do not use a branch mismatch or old revision as a substitute.

## Diagnostics

Use Windows PowerShell to connect: `railway ssh --service mritcong-v2 --environment production`. Only after the Linux root prompt appears, execute:

```sh
cd /var/www/html
setpriv --reuid=www-data --regid=www-data --init-groups -- env HOME=/var/www USER=www-data LOGNAME=www-data php deploy/preflight.php --configuration-only --expect-mail=enabled
setpriv --reuid=www-data --regid=www-data --init-groups -- env HOME=/var/www USER=www-data LOGNAME=www-data php deploy/verify-brevo-sender.php --read-only
pgrep -f '[p]hp artisan queue:work database --queue=mritcong-mail'
```

The first check is configuration only; the normal startup also checks encryption, database identity-related configuration, ledger, administrator, privacy and private files. The second calls `GET https://api.brevo.com/v3/senders` once and prints only a fixed result. It does not send email or establish inbox delivery. Official API reference: https://developers.brevo.com/reference/get-senders. Never paste `env`, `printenv`, `phpinfo`, unrestricted `railway variables`, raw provider responses or `/proc/*/environ` output into chat. Exit SSH with `exit`.

If a new startup fails, collect only named diagnostic messages and deployment ID, keep previous release online, and correct the identified mismatch privately. Do not bypass guards, reset production, or regenerate keys blindly. A passing diagnostic from the older container does not verify the replacement. Roll back to the known working deployment using Railway if necessary; no database rollback is indicated by Phase 14. Recheck HTTP and access after recovery.

## Pre-activation backlog review (existing deployment)

Run this read-only SQL in the correct Supabase project's SQL Editor before applying pending mail settings. It deliberately reports counts only, conservatively including potentially eligible pending/sending/retry/uncertain records. It does not reveal recipients or message payloads.

```sql
BEGIN READ ONLY;
SELECT count(*) AS existing_dedicated_queue_jobs
FROM public.jobs WHERE queue = 'mritcong-mail';
SELECT status, count(*) AS records
FROM public.email_messages
WHERE created_at >= TIMESTAMPTZ '2026-12-05 22:57:28+00'
  AND status IN ('pending','sending','retry_wait','uncertain')
GROUP BY status ORDER BY status;
ROLLBACK;
```

If any row/count is nonzero, review the scope with the organizer before activation; do not delete jobs or move the cutoff to hide the result. Counts are a point-in-time check; stop personnel from creating new requests during the controlled activation. This query does not prove each listed message is eligible and it does not inspect separate legacy queues, which the worker must never drain.

## Normal Phase 14 release

Phase 12 activation is already complete; the activation instructions above are historical/conditional, not routine steps to repeat. Leave public access, provider key and cutoff unchanged. Do not recreate a mail backlog or send synthetic data to production. After the guarded installer passes, review the exact staged inventory and commit; deploy the exact verified revision with no migration flag and no competing automatic release. Verify the new deployment ID, health and public homepage, named startup checks, active worker, private storage and personnel access boundaries. Use read-only sender verification; any additional real email test must be explicitly authorized and addressed to a controlled recipient. Synchronize GitHub only after coordinating automatic deployment. If the new deployment fails, retain or restore the previous working deployment; report logs without secrets.

Phase 13 is already deployed and synchronized. Phase 14 changes presentation only; no schema migration, production variable change, sender change or data reset is required. Use exact verified commit, and coordinate GitHub-triggered deployment so only one replacement runs at a time. Confirm all three public endpoints and repeat representative role-specific read-only UI checks after the active deployment changes. Do not send production test emails or issue certificates to synthetic attendees.

## Phase 15 source-only release

Phase 14 is deployed and synchronized. Phase 15 must pass the guarded installer against `0a47af37a78692244772174b31ad5da76460458f` before committing or pushing. GitHub automatic deployment only; do not run railway up concurrently. No migration flag, production variable change, secret disclosure, queue purge or live synthetic mail. After SUCCESS verify active deployment, /up, /, /login HTTP 200 and redacted normal startup. User defers all hosted manual UI acceptance to Phase 18; record pending results until then.

## Phase 16 source-only release

Baseline `627b0bac7eec78c6696fd3593b37040b599efb30` deployed and synchronized. Use guarded candidate installer; no automatic commit, push or deployment. No migration flag, variable change, mail recipient allowlist or queue cleanup. When complete and approved, push exact tested source once and verify new Railway deployment SUCCESS and /up, /, /login HTTP 200. Keep previous successful deployment available. Existing historical four-column roster records remain readable; new in-progress uploads using old headers must download latest template and retry. Final agreement fields require guest page refresh if a pre-release form is still open. No forced public access disable or production data reset.

## Phase 17 documentation-only release

Phase 16 synchronized at `36af4914f3b49ed5c00bbd2ef475d15c76b11c45`, Railway deployment `675c4cfd-02f1-4c4a-86fb-d0fd6466b2c6` SUCCESS with /up, /, /login HTTP 200. Documentation-only candidate, no migration/variable/dependency change. Use new guarded documentation installer against exact Phase 16 (not old scripts). After approved staging and commit, push once through existing branch and coordinate any triggered Railway deployment; verify published health with same checks. [Operational runbook](phase17/OPERATIONS.md) covers isolated tests and authorized backup/recovery rehearsal; no production backup or restore performed by this package. Physical device, inbox, and full acceptance remain pending until Phase 18.

Phase 20 introduces one additive migration. Its guarded candidate is not a routine deployment. Follow phase20/APPROVED-AMENDMENT-RELEASE.md; wait for test results and authorized matched database/volume backup and offline restore evidence, then coordinate the new apply-27-after-backup release instruction with a restricted-access, mail-disabled window. Do not set the new flag on Phase 18 or push before the coordinated release plan. Resume normal public access and operational Brevo settings afterward; no recipient allowlist.

### Phase 24 revised project-only exception
The exact Phase 23 checkpoint is superseded only after successful guarded Phase 24 installation. Follow [revised release](phase24/REVISED-RELEASE.md) for the explicit apply-28-without-backup instruction, required maintenance/drained-queue checks, zero snack/non-entry request counts, and coordinated deployment of both pending migrations. The only allowed seed is the explicitly authorized empty, disposable current 9th edition after the migration and before public/mail restoration, using the exact guarded SQL. Do not seed any other edition. Earlier backup-required instructions remain the recommended path for genuine operational records; the exception is an owner-accepted project risk, not backup evidence.

Phase 25 R4 is a migration-bearing candidate. See phase25/BULK-MEMBER-VERIFICATION.md; explicit 28→29 plan and guarded migration intent only. Keep production Phase 24 operational until actual local results are reviewed.

## Phase 26 — database consolidation

Phase 26 changes explicit migration instruction to apply-30-after-backup or apply-30-without-backup. Exact Phase 24 (28) or Phase 25 (29) schema can advance to 30 only in final maintenance; currently no push, variable changes or production seed.


## Phase 27 — final usability

No Phase 27 migration. No Railway variable changes for installation or local commit. Phase 28 handles one consolidated production upgrade and restoration of public/Brevo operation using existing migration intent.


## Phase 29

Phase 29 is source-only (30 migrations, 55 public tables). Keep the working public-access and Brevo settings unchanged. No maintenance variables or migration authorization needed. Use guarded installation and commit, then normal source synchronization and health verification.
