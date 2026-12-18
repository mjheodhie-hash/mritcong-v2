# Testing and acceptance

## Phase 14 local gate

Use the guarded installer against exact Phase 13 HEAD. It exports the complete local commit into disposable `mritcong-v2-testing`, applies/verifies the patch, installs locked dependencies and tests before staging. No operational .env, Supabase, real key or live email. Local database identity must be 127.0.0.1:55432, database `mritcong_testing`, non-elevated owner `mritcong_tester`. Mandatory existing Safety.php and schema.php checks; direct read-only psql check first where available. Temporary 26-migration schema must restore to the original empty 13-migration baseline even on failure. Stop if restoration fails; do not reset.

Run the 58 standalone startup checks, 29 standalone workflow-input cases, 8 new email-presentation cases, offline Brevo transport and legacy QA mail policy checks, full unit suite, Blade compilation/lint, full integration suite, schema restoration, frontend build/types, 8 record-list checks and 27 new workflow-presentation checks. Expected 141 unit and 131 integration cases (272 total), with new assertions in existing integration tests. Actual counts and assertions come from the run. Standalone repetitions and JS checks are not additional Pest cases. The installer stages only after all gates pass, no commit or deployment.

## Acceptance

Use UI-WORKFLOW-ACCEPTANCE.md and FUNCTIONAL-VERIFICATION.md. Execute mutation, invalid input, duplicate, race and simulated failure scenarios only in isolated local/staging with synthetic records and fake mail. No production QA edition or recipient-list update. After deployment, confirm new active ID, `/up`, `/`, `/login`, normal startup and authorized personnel screens; no real mail or synthetic production records merely for acceptance. Read-only sender check is available if provider status needs confirmation. Actual mail-client appearance requires separate explicitly authorized controlled messages or local captured MIME previews. Record PASS/FAIL/NOT RUN, browser/device, screen and issue. Do not mark all scenarios passed based on a related test.

## Phase 15 candidate gate

Use Verify-And-Install-Phase15.ps1 against exact Phase 14 HEAD; retain every Phase 14 safety and full regression gate. Add standalone report projection regression, 9 expected unit cases, 1 expected integration workload test and assertions inside existing bulk/competition/security scenarios. Expected 150 unit + 132 integration = 282 Pest cases. Run actual results, not expected numbers. Tests cover pending bulk once vs four participant rows, exact reference-only projection, stale/duplicate/unauthorized selections, dashboard slice round-trip, competition format and scope, query-count guard during competition CSV streaming, 125 synthetic references across three pages and complete filtered CSV, every member email tied to their current occupant. No production writes. Full manual verification deferred until after Phase 18, not replaced by HTTP 200. See PHASE15-REPORT-ACCEPTANCE.md.

## Phase 16 candidate gate

Run Verify-And-Install-Phase16.ps1 against Phase 15 HEAD; all previous checks remain mandatory. Expected 150 unit + 134 integration = 284 Pest cases, subject to actual runner output. New integration cases for committee audit scoping and repeated representative email with stale roster preview; existing cases strengthened for final consent, strict template, public homepage prop minimization, missing/invalid fields and rejection message. Separate-session stale-preview scenario is simulated sequentially, not a parallel load test. No real mail or production data. See PHASE16-WORKFLOW-ACCEPTANCE.md for complete manual checks after Phase 18.

### Phase 16 revision 3 Blade regression gate

Revision 2 local diagnostics passed all 150 unit tests (1,547 assertions), local read-only PostgreSQL identity verification, and the original isolated baseline check. The installer correctly stopped before schema upgrade and integration testing when compiled competition registration Blade PHP failed lint. Consecutive Blade directives must be separated (for example, end the payment conditional on its own line before beginning the guest-only final acknowledgment). Revision 3 corrects that directive boundary and retains the mandatory full compiled-view lint before integration tests. These Revision 2 results are diagnostic history, not a completed Revision 3 runtime gate.

### Phase 16 revision 4 fixture correction

Revision 3 local diagnostics passed all 150 unit tests (1,547 assertions), the read-only database identity check, and lint for all 37 compiled Blade files. Integration produced 133 passed, one failed (7,240 assertions); guarded restoration returned the isolated schema to the original 13 migrations. The repeat-representative test used the shared paid-registration fixture for a free congress, which correctly failed the existing payment guard. Revision 4 removes those paid fields from the free test fixture, explicitly tests that stale payment details are rejected without creating rows, and asserts no payment claims are created. Application rules remain unchanged. Revision 4 still requires all runtime gates, including frontend checks not reached in Revision 3.

## Phase 16 final runtime gate (user result)

Revision 4 passed 150 unit (1,547 assertions), 134 integration (7,253 assertions), total 284 tests/8,800 assertions; 37 compiled Blade templates, original 13-migration baseline restoration, frontend build/types, 8 record-list and 27 workflow-presentation cases; 40 staged files. Deployed and synchronized at `36af4914f3b49ed5c00bbd2ef475d15c76b11c45`. Phase 17 documentation-only patch retains these exact runtime sources and uses patch/hash/inventory and documentation structure checks; it does not rerun the 284 tests or replace future runtime release gates. [Evidence and demo guide](phase17/TEST-AND-DEMO.md) and [final acceptance matrix](phase17/PHASE18-ACCEPTANCE.md).

## Phase 18 candidate
The single guarded local installer retains every Phase 16 R4 gate. Expected 150 Unit + 136 Integration = 286 cases; report actual totals, not forecasts. The new competition provider scenarios check same-fee addition and replacement, admin/registration committee refusal, invalid consent/reason/code/duplicate/size/stale revision, bad or tampered PDF, persistent old member and evidence/audit, stale approval, required document review, identity assignment, paid per-contestant fee guard and no amendment email. Guest route protection is extended. Verify separate-session races, original required documents after correction, archive/other edition and simulated storage failures in the isolated manual acceptance. Builder does not have the required PHP/Composer/PostgreSQL/PowerShell or installed frontend dependencies, so no runtime pass is claimed. See [release gate](phase18/RELEASE-GATE.md) and [A01–A33](phase17/PHASE18-ACCEPTANCE.md).

## Phase 19 technical assurance candidate

Phase 18 actual result: 150 unit (1,547 assertions), 136 integration (7,503 assertions), total 286/9,050. Full guards, 37 Blade, isolated schema restored, frontend and presentation passed. Phase 19 adds 2 integration cases: 300 sequential service submissions, duplicate/replay/301st capacity refusal, exact six-page report and CSV parity, plus simulated receipt write failure/rollback and same-ticket retry. Expected 150+138=288 cases; runtime gate pending user execution. Sequential observations are not parallel HTTP or production capacity; simulated adapter failure is not a physical volume failure. No production writes or live email. Actual manual A01–A33 remain NOT RUN until final acceptance. See phase19/TECHNICAL-ASSURANCE.md.

Phase 20 candidate: 150 unit + 141 integration expected (291), full existing tests plus three approved-amendment scenarios in BulkRegistrationTest. Schema guard 27 migrations/60 tables and original 13/55 restore. Actual counts, runtime, SQL constraints, lint, build, types and isolated fixture checks must pass the guarded installer. No live service or mail; not equivalent to concurrent HTTP workload or actual provider/volume failure. See phase20/APPROVED-AMENDMENT-RELEASE.md for specifically deferred final acceptance.

## Phase 21 candidate
Phase 20 actual prior run: 150 unit / 1,547 assertions, 141 integration / 8,621 assertions = 291 total / 10,168 assertions, 37 Blade lint, original schema restoration, frontend build/types and 27 presentation cases. A duplicate terminal output color parameter errored after all 20 files were staged; subsequent manifest/index verification and commit passed. Phase 21 installer corrects this and retains all 291 expected Pest cases and the full prior local isolated regression. After Pest and an empty schema check, the installer invokes the standalone three-batch/eight-worker `parallel-registration.php --probe` in the temporary 27-migration/60-table schema. Real distinct PHP/PostgreSQL workers must be observed blocked on database locks before release; compare committed identities, references, capacity, acknowledgments and zero side effects, then remove only known synthetic fixture records and recheck empty schema. Restore 13 migrations/55 tables as before. All actual results pending: builder lacks required PHP/PostgreSQL/Composer/PowerShell and frontend dependencies. No production contact. This is service-level not HTTP/browser concurrency. See phase21/CONCURRENT-REGISTRATION-ASSURANCE.md.

Phase 21 R1 actual: 150+141=291 Pest cases, 10,168 assertions, empty 27/60 after Pest; all three races and 8 waiting backend workers passed. Append-only protection blocked synthetic fixture cleanup (QueryException; exact SQLSTATE not logged), then the original schema recovery correctly refused nonempty tables. R2 explicitly verifies only the exact reported fixtures and no unrelated rows before transactional local-only recovery, restores every trigger state before commit, then runs the unmodified legacy restoration and all regression checks. Do not treat R1 as a full release pass.

## Phase 22 cross-module regression

Phase 21 R2 actual reported results: 150 unit / 1,547 and 141 integration / 8,621 (291 / 10,168); three contention batches/eight worker processes, guarded cleanup and exact original 13/55 schema restored; frontend build/types and 8 + 27 JS tests passed. Phase 22 retains all gates and 291 expected Pest cases, adding assertions in three amendment and three evaluation/delivery scenarios. See [matrix](phase22/CROSS-MODULE-ASSURANCE.md). Runtime counts pending; require isolated 127.0.0.1:55432 / mritcong_testing / mritcong_tester only, original clean baseline first, fresh disposable source, all new assertions, concurrency, restoration, build/types. No production email or backup tasks and no retained-fixture recovery switch. Report actual counts and final staged inventory; the guard never commits or pushes.

## Phase 23 final local gate

Phase 22 actual owner-reported 150/1,547 unit and 141/8,923 integration (291/10,470), +302 assertions, all existing guard/concurrency/restore/frontend/presentation checks. New Phase 23 data-provider case exercises pending reservation across public store, pending roster correction and release after decline. Existing bulk test adds exact stale capacity, rollback/file/counter/audit and final individual slot checks; three existing amendment cases inject delivery-not-ready after valid review and assert transaction rollback. Expected 150 unit + 142 integration = 292 tests, actual counts pending. Full original isolated schema checks, Phase 21 eight-worker probe and restoration remain required. Separate concurrent HTTP and real device/provider/volume acceptance deferred; no production synthetic testing. See [final checklist](phase23/FINAL-ACCEPTANCE.md).

### Phase 24 candidate
Retain the Phase 23 regression suite, add one attendance-only migration assurance test (293 expected total Pest tests, 150 unit/143 integration), verify 28 migrations/59 tables and add `php scripts/verify-release-intent.php` (17 intentional-mode cases) and `php tests/Integration/verify-dashboard-seed.php` in the upgraded isolated guarded runner (37 count checks, 4 refusals and rollback). Actual result pending; no external services or real data for these tests. Demo SQL is explicitly synthetic; the only authorized hosted target is the guarded empty disposable current 9th edition after the additive migration and before normal public/mail restoration.

Phase 25: revised competition integration provider tests cover attendee IDs, verified email self-prefill, missing/invalid IDs, duplicate roles, staff authorization and pending reservations. Run the complete guarded regression; candidate test evidence pending.

- Phase 25 R2: see [workflow and design refinement](phase25/WORKFLOW-AND-DESIGN-REFINEMENT.md) for the consolidated UI, attendee ID, consent, demonstration phone repair and acceptance requirements.

- Phase 25 R4: consolidated UI, roster import and attendee ID corrections plus implemented independent bulk member verification candidate. See [workflow](phase25/WORKFLOW-AND-DESIGN-REFINEMENT.md), [verification](phase25/BULK-MEMBER-VERIFICATION.md) and [ERD](phase25/BULK-MEMBER-VERIFICATION-ERD.md). Exact Phase 24 base; 29 candidate migrations; full isolated runtime and final hosted acceptance pending.

## Phase 26 — database consolidation

Phase 26 requires full existing unit/integration/concurrency/Blade/build/types/browser fixture gates. Added populated Phase 25 upgrade with match of legacy identities and business facts, occupied retired-table refusal, tamper and rollback refusal, exact 55 table inventory and fresh 30-ledger seed. Actual workstation results pending.

R2 additionally verifies refusal of occupied evaluation extension history, archive of an old entry limit with version fields unchanged, absence of retired foreign key columns, and same-count schema recovery based on exact migration ledger.

Original Phase 26 user-reported runtime: 295 tests, 11,356 assertions, concurrency, populated legacy upgrade, exact 13/55 restoration, compiled frontend and eight responsive fixture viewports passed. R3 is a source delta from that verified local checkpoint; its additional 55-table runtime checks still need execution.

R3 runtime reported: 150 unit + 145 integration cases, 11,356 assertions, 39 compiled Blade files, 3 concurrency batches / 8 workers and populated legacy upgrade passed; current demo seed raised SQLSTATE 42703 from obsolete cv.entry_capacity. R4 removes only that active predicate, adds guards against both retired columns and the retired evaluation extension table, and checks active demo SQL for retired identifiers. Legacy fixture remains unchanged. Run the corrected seed gate before repeating the full isolated integration suite.


## Phase 27 — final usability

Run Phase 27 source/React rendered ChoiceField tests and extended eight-viewport compact-filter fixture alongside the full Phase 26 R4 gates. Prior R4 owner-reported regression passed; candidate runtime verification is required.


## Phase 29

Phase 29 adds source contracts, admin lifecycle validation (confirmation, invalid/past dates, stale revision, unchanged identity), recorded-attendance preservation and successful rescheduling, guest routes, preview projection and responsive full-row focus fixture. Guarded local suite plus hosted/manual acceptance remains mandatory.

- Homepage hotfix: run `node scripts/verify-phase27-usability.mjs`, `node scripts/verify-phase29-polish.mjs`, `npm run types:check`, `npm run build` and `node deploy/verify-frontend-manifest.mjs`. The manifest gate checks each lazy Inertia page, app entry and CSS asset for existence and nonzero size; build failures cannot deploy. Hosted homepage HTTP 200 and live appearance preview remain required. Prior backend regression does not exercise Vite because those tests call withoutVite().

- Date and roster guide refinement: verify the shared homepage source contract and run the displayed role examples plus education/year combinations through the real isolated BulkRoster CSV/TSV/XLSX parser, including mixed-case roles, blank and independently supplied academic details, bounded free text, legacy values, dynamic report filtering in SQLite memory and invalid types using scripts/verify-bulk-roster-guide.php. Run TypeScript and actual Vite build with the mandatory deploy/verify-frontend-manifest.mjs gate. Hosted acceptance: verify date/venue/host, appearance preview, guide open/close and continuation, mobile layout, valid roster preview and invalid roster feedback.
