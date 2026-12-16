# Current development state

Phase 16 is committed, synchronized and deployed. Its consolidated hosted manual acceptance is deferred by the user until the end of Phase 18, before any subsequent phase. This is not an official operational acceptance.

- Branch: `feature/post-defense-redevelopment`.
- Authoritative baseline: `36af4914f3b49ed5c00bbd2ef475d15c76b11c45`.
- Phase 14: user-reported guarded local regression 272 Pest tests, 8,324 assertions; 46 staged files, no migrations or dependency changes. Railway active deployment `4f1af72c-5689-40b4-9d8a-09d95fd346c6` SUCCESS (2026-12-15 Asia/Manila). /up, /, /login HTTP 200. Startup read-only preflight: 26 migrations, 14 private references, 1 verified active administrator, 0 queued jobs. Email mode enabled, scoped worker launched; startup did not test provider delivery. The repeated Phase 14 install/commit guard correctly rejected an already-advanced HEAD.
- Phase 13 manual smoke tests passed, but they are not Phase 14 acceptance. Actual camera, PDF fidelity, accessibility, browser/email clients and large parallel workloads remain to be exercised.
- Production: Railway Apache Docker, Supabase PostgreSQL, private volume, Laravel 13/PHP 8.5, React/Inertia, Tailwind, Brevo API. Phase 12 sender authorization and controlled password reset inbox receipt were confirmed; delivery webhook receipt was not established.
- Keep `MRITCONG_PUBLIC_ACCESS=true`, credentials, TLS, volume and cutoff `2026-12-05T22:57:28Z`. Dedicated delivery uses the actual eligible recipient derived from the workflow. No `MRITCONG_QA_RECIPIENTS` at any phase or normal future edition operation. Generic mailer remains array; reserved example/test domains are blocked in production.
- Entry attendance only; historical snack data remains, snack operations disabled.

## Phase 15 completed

Analytics, reporting and performance: shared current-occupant facts for attendance/evaluation/certificates, one grouped registration stage aggregate, distinct one-row-per-registration reference reports, allow-listed column selection for CSV/XLSX/print, dashboard slicer continuity and per-status drill-down, competition dashboard filter export (authorized committee only), removal of per-entry two-query export pattern, admin scanner shortcut removed. No new migrations, dependencies, live email or production variables. Existing report limits retained. See PHASE15-REPORT-ACCEPTANCE.md.

The Phase 15 candidate was built against a sanitized reconstruction of Phase 14; modified baseline files are checked against the exact GitHub revision. Full committed local source (including .npmrc and binary fixtures) remains authoritative. The builder does not have PHP/Composer/PostgreSQL/TypeScript dependencies or Windows PowerShell; runtime regressions and build are mandatory local installation gates, not claimed as passed. User reported passing 282 Pest tests (150 unit, 132 integration), 8,667 assertions. Railway deployment `cb7aa3aa-5817-4985-902d-f3677167fcef` SUCCESS on 2026-12-16 Asia/Manila; /up, /, /login HTTP 200, public access enabled, 26 migrations, 14 private references, 1 active verified administrator, 0 queued jobs, operational email configuration and scoped worker enabled. No new provider-delivery evidence.

User's additional requirements are tracked in REQUIREMENTS.md and ROADMAP.md. Those not implemented in this candidate must be resolved or explicitly acknowledged before Phase 18 manual acceptance.

## Phase 16 completed

User-reported R4 isolated regression: 150 unit (1,547 assertions), 134 integration (7,253 assertions), 284 total and 8,800 assertions. 37 compiled Blade templates passed; original 13-migration isolated database restoration, offline regressions, build and TypeScript, 8 record-list and 27 workflow presentation checks passed. 40 files staged then committed and synchronized at the authoritative baseline. Active Railway deployment `675c4cfd-02f1-4c4a-86fb-d0fd6466b2c6` SUCCESS on 2026-12-16 Asia/Manila; /up, /, /login HTTP 200, service Online, public access enabled; preflight 26 migrations, 14 private references, 1 active verified administrator, 0 queued jobs. Operational mail configuration and scoped worker launched; no evidence of fresh provider authorization/inbox receipt from this startup alone. Initial consent before collection and final explicit confirmation retained, committee audit scope, strict new eight-column rosters, distinct representative vs attendee email, safe rejection wording and eligibility. See PHASE16-WORKFLOW-ACCEPTANCE.md.

## Phase 17 documentation candidate

See [Phase 17 handover index](phase17/README.md). Documentation, data model/diagrams, user guide, operational runbook, test evidence, demonstration, requirement traceability and consolidated Phase 18 acceptance. No runtime code, schema, dependency, config, mail or hosted data changes. G01 controlled post-submission competition roster change remains open for owner resolution; no unsupported workflow claimed. Actual browser/phone/accessibility/PDF/inbox, parallel load/failure and backup/restore evidence remain pending. Phase 19 blocked until Phase 18 manual acceptance and explicit user approval.

## Phase 18 candidate

Phase 17 synchronized at `07dbd18aac4eeb914a90d292e5aaa81a6551fbf9`; user-reported active Railway deployment `7422148c-6628-42c5-a629-c416dfd2ede7` SUCCESS and /up, /, /login HTTP 200. Phase 18 adds authorized pending/on-hold competition roster additions and replacements with revision check, PDF authorization, preserved history and fresh review. Same-fee only; approved entries cannot reopen. Full runtime regression, backup/restore, consolidated manual acceptance and owner approval remain pending; no new migrations/dependencies/variables. See [Phase 18 release gate](phase18/RELEASE-GATE.md).

## Phase 18 actual technical result and Phase 19 test-only candidate

User reported Phase 18 local 286 Pest cases/9,050 assertions (150 unit/1,547, 136 integration/7,503), 37 Blade lint, original isolated schema restoration and frontend/standalone checks passed. Commit `67e4fec32680eeae3062d1c14934113ac0da557d` synchronized; Railway `503b1d0b-b286-4ce5-ada7-9f1ecf965738` SUCCESS, three HTTP 200 endpoints, preflight 26 migrations/14 private references/1 active verified administrator/0 queued jobs, public access and scoped email worker. Read-only Brevo sender PASS (no message sent). Actual backup/restore evidence and inbox/manual acceptance remain separate. Owner deferred all consolidated manual verification to the final acceptance step. [Phase 19 technical assurance](phase19/TECHNICAL-ASSURANCE.md) adds test-only 300 synthetic sequential registration/report and simulated receipt-storage rollback/retry; expected 288 cases, not yet run.

## Phase 20 candidate (not installed)
Phase 19 user reported 288 tests / 9,729 assertions, 300 sequential synthetic submissions in 3.73 s (median 9.5 ms, p95 25.8 ms); simulated write failure rollback passed. Local commit ec143dafd02484686d327ac27f175c82872f61b9 is one ahead of hosted Phase 18. Owner confirmed controlled approved-entry amendment rules. Phase 20 candidate adds one protected additive migration, proposed vs effective roster, supplemental payment and independent review, separately scoped decision notice; see [Phase 20](phase20/APPROVED-AMENDMENT-RELEASE.md). No production mutation, new mail or acceptance. Runtime gate pending; do not push before backup/restore and coordinated migration.
