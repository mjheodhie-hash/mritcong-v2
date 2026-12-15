# Current development state

Phase 13 is completed and synchronized, based on the user's December 15, 2026 regression, manual and final Railway reports. Phase 14 is a source candidate until its guarded regression and acceptance gates pass.

- Branch: `feature/post-defense-redevelopment`.
- Authoritative baseline: `0acf47bdc493e33feae77db37cde4c8b141d71f7`.
- Phase 13: 264 Pest tests (133 unit, 131 integration), 8,306 assertions, 58 standalone startup cases, 29 workflow input cases, 36 compiled Blade views, frontend build/types and 8 record-list checks passed. Database session lock contention passed. Isolated schema restored to empty 13 migrations and 55 tables. Temporary full schema has 26 migrations and 59 tables.
- Production: Railway Apache Docker, Supabase PostgreSQL, private volume, Laravel 13/PHP 8.5, React/Inertia, Tailwind, Brevo API. Phase 13 active GitHub-triggered deployment `8c0cb4c0-5bd2-4a3e-8a2e-5b46f39a6ca1` SUCCESS, `/up`, `/`, `/login` HTTP 200; 14 reported manual smoke checks passed. Phase 12 verified Brevo sender authorization and password reset inbox receipt (one attempt, accepted in four seconds). No delivery webhook receipt established.
- Keep `MRITCONG_PUBLIC_ACCESS=true`, existing credentials, TLS, volume and cutoff `2026-12-05T22:57:28Z`. Operational recipients come from authorized workflows; no `MRITCONG_QA_RECIPIENTS` required now, during future edition operations or at Phase 18.
- Entry attendance only; historical snack data remains, snack operations disabled by existing decisions and tests.

## Phase 14 candidate

Shared interface and navigation refinements, immediate phone and password mismatch feedback, mobile/public form layout, accessible controls, filter scope feedback, camera pause/recovery and certificate sample-name placement. Email frame and password reset action improved; unchanged delivery authorization, template version binding, plaintext content, attachments and cutoff. No new migrations or dependencies. See UI-WORKFLOW-ACCEPTANCE.md and FUNCTIONAL-VERIFICATION.md. Expected 272 Pest tests (141 unit, 131 integration), not yet executed. The standalone email presentation (8), workflow presentation (27), startup (58), workflow input (29), record-list (8) and TypeScript transpile syntax checks passed in the package builder. Full PHP 8.5, Laravel, PostgreSQL, Blade, frontend build/types and actual browser/device validation remain installer/acceptance gates. Do not claim release-ready from syntax checks alone.
