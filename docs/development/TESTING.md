# Testing and acceptance

## Phase 13 local gate

Use the guarded installer against exact Phase 12 HEAD. It exports complete committed files into disposable `mritcong-v2-testing`, applies and checks the patch, installs locked dependencies and tests before staging. No operational .env, Supabase, real key or real mail. Local database identity must be 127.0.0.1:55432, database `mritcong_testing`, non-elevated owner `mritcong_tester`. Mandatory existing Safety.php and schema.php checks; direct read-only psql check first where available. Temporary 26-migration schema is restored to empty 13-migration baseline even on test failure. Stop if restoration fails; do not reset.

Run 58 standalone startup checks, 29 standalone workflow-input checks, offline Brevo transport and legacy QA policy checks, unit suite, Blade compilation/lint, integration suite, schema restoration, frontend build/types and record-list checks. Expected 133 unit and 131 integration cases (264 total, including the 29 input cases and five new integration methods; standalone repetitions not additional unique Pest tests). Actual counts and assertions must come from the run. The new independent database cache lock test uses two verified local connections, with unique lock key and targeted cleanup; it is not parallel HTTP load. The guarded installer stages only after all gates pass and does not commit or deploy.

## Acceptance

Use FUNCTIONAL-VERIFICATION.md as a consolidated coverage and manual acceptance record. Execute mutation, error, duplicate, race and simulated failure scenarios only in isolated staging/local testing with synthetic data and fake mail. No public QA edition or QA recipient environment update is required. Do not create synthetic attendees in production. After deployment confirm public homepage and /up, new deployment ID, full startup, role restrictions, sender read-only check and worker. A real controlled email test is optional only with explicit recipient authorization; Phase 12 already verified password reset delivery. Record actual results, failures, source checkpoint and deployment ID; do not mark a scenario passed merely because a related test exists.
