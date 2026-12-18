# Current development state

Phase 16 is committed, synchronized and deployed. Its consolidated hosted manual acceptance is deferred by the user until the end of Phase 18, before any subsequent phase. This is not an official operational acceptance.

- Branch: `feature/post-defense-redevelopment`.
- Authoritative baseline: `36af4914f3b49ed5c00bbd2ef475d15c76b11c45`.
- Phase 14: user-reported guarded local regression 272 Pest tests, 8,324 assertions; 46 staged files, no migrations or dependency changes. Railway active deployment `4f1af72c-5689-40b4-9d8a-09d95fd346c6` SUCCESS (2026-12-15 Asia/Manila). /up, /, /login HTTP 200. Startup read-only preflight: 26 migrations, 14 private references, 1 verified active administrator, 0 queued jobs. Email mode enabled, scoped worker launched; startup did not test provider delivery. The repeated Phase 14 install/commit guard correctly rejected an already-advanced HEAD.
- Phase 13 manual smoke tests passed, but they are not Phase 14 acceptance. Actual camera, PDF fidelity, accessibility, browser/email clients and large parallel workloads remain to be exercised.
- Production: Railway Apache Docker, Supabase PostgreSQL, private volume, Laravel 13/PHP 8.5, React/Inertia, Tailwind, Brevo API. Phase 12 sender authorization and controlled password reset inbox receipt were confirmed; delivery webhook receipt was not established.
- Keep `MRITCONG_PUBLIC_ACCESS=true`, credentials, TLS, volume and cutoff `2026-12-05T22:57:28Z`. Dedicated delivery uses the actual eligible recipient derived from the workflow. No `MRITCONG_QA_RECIPIENTS` at any phase or normal future edition operation. Generic mailer remains array; reserved example/test domains are blocked in production.
- Entry attendance only; Phase 24 R2 removes the retired snack table and checkpoint column only when all historical snack/non-entry scan counts are zero. Immutable audit history is retained.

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

## Phase 21 local assurance candidate
Phase 20 local commit `7ed35f31623e59b626a6ad1e31b10dcfb5088abe` confirmed clean, ahead two of hosted Phase 18. Actual terminal log confirms 291 Pest cases / 10,168 assertions, 37 Blade lint, original schema restoration, frontend build/types and presentation passed; a duplicate output color parameter failed only after staging. Subsequent manifest verification and commit succeeded. Production readiness reports 26 migrations, PostgreSQL 17.12, zero unresolved email/job items, one active verified administrator and no amendment table. Owner deferred maintenance and production backup/recovery to continue development. Phase 21 adds only an independent multi-process registration contention test and documentation; no new migration or runtime changes. Actual Phase 21 full gate is pending; see [concurrent registration assurance](phase21/CONCURRENT-REGISTRATION-ASSURANCE.md). No push or live system changes.

Phase 21 R1 actual terminal log: complete 291/10,168 Pest suite and all concurrent races passed; fixture cleanup raised a database QueryException and original isolated restoration refused, so main staging did not occur. R2 adds strict synthetic fixture recovery and transactional test-only restoration of named trigger states, no runtime or migration change. Actual R2 gate pending.

## Latest checkpoint — Phase 21 and Phase 22 candidate

Phase 21 R2 is locally committed at `9729e8fdb4adb50829f2ab164add5bb9476aaff2` (reported clean branch ahead three). Owner-reported guarded regression: 291 tests / 10,168 assertions, all three contention batches/eight workers and exact synthetic cleanup, original 13/55 schema restored, frontend and JS gates passed. Phase 22 extends the existing amendment and evaluation/certificate cases to prove cross-module isolation and effective list/export parity. Candidate only: actual new runtime checks pending. Production remains Phase 18 at the last confirmed deployment; Phase 20 migration, production backup/recovery and final manual sign-off remain outstanding. See [Phase 22 assurance](phase22/CROSS-MODULE-ASSURANCE.md). Earlier pending Phase 21 statements are historical, superseded by the successful R2.

## Latest checkpoint — Phase 22 actual and Phase 23 candidate

Phase 22 locally committed at `e5f1fd9647a88bec9047bbc295428cb9d0297d37`, branch clean and ahead four, 291/10,470 actual owner-reported with full restore/build/concurrency/presentation gates. Phase 23 candidate fixes pending competition amendment reservation consistency across member-claiming routes and adds conflict, stale capacity and atomic decision-failure assertions. No migration or dependency changes, actual runtime result pending. Planned last development phase; unresolved runtime failures must still be fixed. Phase 24 is coordinated release and single consolidated manual acceptance. Last verified production remains Phase 18; Phase 20 migration and authorized consistent backup/recovery evidence required before releasing this branch. Read [final technical assurance](phase23/FINAL-TECHNICAL-ASSURANCE.md) and [final acceptance](phase23/FINAL-ACCEPTANCE.md).

## Phase 23 actual and revised Phase 24 candidate

Owner confirmed 292 Pest tests / 10,688 assertions and clean local Phase 23 commit `36aabaf5f375518cf6f360afc61541a51a2285e6`. Source readiness passed; hosted restricted Phase 18 private-volume archive was prepared but database backup/restore did not complete. Owner declined further backup/recovery for the project and accepts the risk. Revised attendance-only [Phase 24 release](phase24/REVISED-RELEASE.md) adds explicit no-backup acceptance (not backup-confirmed), stricter migration safeguards, guarded fictional current-edition SQL and isolated tests. Owner confirmed edition ID 3 is empty and authorized its disposable demonstration use only; never mix demonstration and genuine records. No hosted migration, production seed, synchronization or manual sign-off yet.

Phase 25 candidate replaces competition private member codes with existing personalized congress attendee IDs. See [Phase 25](phase25/ATTENDEE-ID-COMPETITION.md). Release and acceptance pending.

- Phase 25 R2: see [workflow and design refinement](phase25/WORKFLOW-AND-DESIGN-REFINEMENT.md) for the consolidated UI, attendee ID, consent, demonstration phone repair and acceptance requirements.

- Phase 25 R4: consolidated UI, roster import and attendee ID corrections plus implemented independent bulk member verification candidate. See [workflow](phase25/WORKFLOW-AND-DESIGN-REFINEMENT.md), [verification](phase25/BULK-MEMBER-VERIFICATION.md) and [ERD](phase25/BULK-MEMBER-VERIFICATION-ERD.md). Exact Phase 24 base; 29 candidate migrations; full isolated runtime and final hosted acceptance pending.

## Phase 26 — database consolidation

Phase 26 R3 local-only follow-up candidate, Phase 25 committed at 831dfbf2e2283af1f09ea87dd93151d6b8b1feca. Production remains Phase 24 until consolidated deployment. Target 30 migrations / 55 public tables; local runtime results pending.

Original Phase 26 local checkpoint 74411b9e1e39a03bf9b3f7f79e79fa66516e78fb: owner reported 295 passing tests (150 unit / 1,547 assertions, 145 integration / 9,809 assertions), isolated 30/56 candidate and original 13/55 baseline restored, guarded seed/concurrency/compiled frontend and eight Chromium fixture viewports passed. R3 carries the uninstalled R2 additional retirement changes onto this committed source; runtime R3 results remain pending. Production stays at Phase 24.

R3 owner-reported isolated 30/55 schema, all 295 Pest cases / 11,356 assertions, Blade lint of 39 files, all concurrency cases and populated legacy upgrade passed. Current demonstration SQL failed only because a removed entry_capacity column remained in its competition lookup. Original 13/55 empty test baseline restored. R4 corrects the active seed, adds schema-refusal and static demo SQL checks; R4 runtime remains pending.


## Phase 27 — final usability

Phase 26 R4 owner-reported full isolated regression and local commit b1ce814cd3e6f838dd83ced4a0ee0390c56a9984; Phase 27 presentation-only candidate. Production remains Phase 24; 30 migration ledger entries and 55 public application tables expected after final consolidated upgrade.


## Phase 29

Phase 29 candidate adds shared homepage preview, attendee service discovery, consistent guest/personnel controls and guarded current-edition details/date editing. No database/dependency changes; runtime and manual acceptance pending.

Phase 29 R3 owner-reported 299 tests / 11434 assertions and eight browser fixture widths passed; source synchronized at 2060331f4acc09701d2df9bcd3904b22d0165e72. Date-edit follow-up implements the revised owner requirement. Existing evidence is preserved; updated regression and hosted verification remain pending.

- Homepage asset hotfix (after Phase 29 date update): production diagnostic found that the homepage data and JSON serialization pass, but the Vite manifest lacked the welcome page entry. Reusable homepage content now lives outside the Inertia page modules so the public route and live appearance preview share content without importing a page as a component. No schema or email changes. Hosted acceptance is pending.

- Post-homepage-hotfix refinement: the shared public/appearance-preview hero emphasizes the configured congress date, with venue/address immediately below the edition title and host institution alongside it. The public and staff-assisted bulk form now presents an accessible, responsive column guide with optional free-text education/year examples and case-insensitive role examples before file selection. No business rule, migration, registration records or email changes.
