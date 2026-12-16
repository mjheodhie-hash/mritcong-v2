# Current development state

Phase 15 is committed, synchronized and deployed. Its consolidated hosted manual acceptance is deferred by the user until the end of Phase 18, before any subsequent phase. This is not an official operational acceptance.

- Branch: `feature/post-defense-redevelopment`.
- Authoritative baseline: `627b0bac7eec78c6696fd3593b37040b599efb30`.
- Phase 14: user-reported guarded local regression 272 Pest tests, 8,324 assertions; 46 staged files, no migrations or dependency changes. Railway active deployment `4f1af72c-5689-40b4-9d8a-09d95fd346c6` SUCCESS (2026-12-15 Asia/Manila). /up, /, /login HTTP 200. Startup read-only preflight: 26 migrations, 14 private references, 1 verified active administrator, 0 queued jobs. Email mode enabled, scoped worker launched; startup did not test provider delivery. The repeated Phase 14 install/commit guard correctly rejected an already-advanced HEAD.
- Phase 13 manual smoke tests passed, but they are not Phase 14 acceptance. Actual camera, PDF fidelity, accessibility, browser/email clients and large parallel workloads remain to be exercised.
- Production: Railway Apache Docker, Supabase PostgreSQL, private volume, Laravel 13/PHP 8.5, React/Inertia, Tailwind, Brevo API. Phase 12 sender authorization and controlled password reset inbox receipt were confirmed; delivery webhook receipt was not established.
- Keep `MRITCONG_PUBLIC_ACCESS=true`, credentials, TLS, volume and cutoff `2026-12-05T22:57:28Z`. Dedicated delivery uses the actual eligible recipient derived from the workflow. No `MRITCONG_QA_RECIPIENTS` at any phase or normal future edition operation. Generic mailer remains array; reserved example/test domains are blocked in production.
- Entry attendance only; historical snack data remains, snack operations disabled.

## Phase 15 completed

Analytics, reporting and performance: shared current-occupant facts for attendance/evaluation/certificates, one grouped registration stage aggregate, distinct one-row-per-registration reference reports, allow-listed column selection for CSV/XLSX/print, dashboard slicer continuity and per-status drill-down, competition dashboard filter export (authorized committee only), removal of per-entry two-query export pattern, admin scanner shortcut removed. No new migrations, dependencies, live email or production variables. Existing report limits retained. See PHASE15-REPORT-ACCEPTANCE.md.

The Phase 15 candidate was built against a sanitized reconstruction of Phase 14; modified baseline files are checked against the exact GitHub revision. Full committed local source (including .npmrc and binary fixtures) remains authoritative. The builder does not have PHP/Composer/PostgreSQL/TypeScript dependencies or Windows PowerShell; runtime regressions and build are mandatory local installation gates, not claimed as passed. User reported passing 282 Pest tests (150 unit, 132 integration), 8,667 assertions. Railway deployment `cb7aa3aa-5817-4985-902d-f3677167fcef` SUCCESS on 2026-12-16 Asia/Manila; /up, /, /login HTTP 200, public access enabled, 26 migrations, 14 private references, 1 active verified administrator, 0 queued jobs, operational email configuration and scoped worker enabled. No new provider-delivery evidence.

User's additional requirements are tracked in REQUIREMENTS.md and ROADMAP.md. Those not implemented in this candidate must be resolved or explicitly acknowledged before Phase 18 manual acceptance.

## Phase 16 candidate

Workflow and security corrections documented in PHASE16-WORKFLOW-ACCEPTANCE.md. Mandatory isolated installer gate expected 284 Pest cases (150 unit, 134 integration) plus expanded assertions and all prior checks. Actual counts and status remain pending. No runtime PHP/Blade/DB/Pest/build/type success is claimed in the package builder; no production edits made. Initial privacy gate retained before data processing, plus server-enforced final confirmation. Historical audit roles that cannot be safely attributed remain admin-only. New strict bulk roster templates apply to uploads, not historical evidence. Competition rejection uses explicitly recipient-facing message, not old internal notes.
