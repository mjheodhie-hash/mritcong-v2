# Testing and acceptance

## Phase 14 local gate

Use the guarded installer against exact Phase 13 HEAD. It exports the complete local commit into disposable `mritcong-v2-testing`, applies/verifies the patch, installs locked dependencies and tests before staging. No operational .env, Supabase, real key or live email. Local database identity must be 127.0.0.1:55432, database `mritcong_testing`, non-elevated owner `mritcong_tester`. Mandatory existing Safety.php and schema.php checks; direct read-only psql check first where available. Temporary 26-migration schema must restore to the original empty 13-migration baseline even on failure. Stop if restoration fails; do not reset.

Run the 58 standalone startup checks, 29 standalone workflow-input cases, 8 new email-presentation cases, offline Brevo transport and legacy QA mail policy checks, full unit suite, Blade compilation/lint, full integration suite, schema restoration, frontend build/types, 8 record-list checks and 27 new workflow-presentation checks. Expected 141 unit and 131 integration cases (272 total), with new assertions in existing integration tests. Actual counts and assertions come from the run. Standalone repetitions and JS checks are not additional Pest cases. The installer stages only after all gates pass, no commit or deployment.

## Acceptance

Use UI-WORKFLOW-ACCEPTANCE.md and FUNCTIONAL-VERIFICATION.md. Execute mutation, invalid input, duplicate, race and simulated failure scenarios only in isolated local/staging with synthetic records and fake mail. No production QA edition or recipient-list update. After deployment, confirm new active ID, `/up`, `/`, `/login`, normal startup and authorized personnel screens; no real mail or synthetic production records merely for acceptance. Read-only sender check is available if provider status needs confirmation. Actual mail-client appearance requires separate explicitly authorized controlled messages or local captured MIME previews. Record PASS/FAIL/NOT RUN, browser/device, screen and issue. Do not mark all scenarios passed based on a related test.
