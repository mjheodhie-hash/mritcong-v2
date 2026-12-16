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
