# Current development state

Phase 14 is committed, synchronized and deployed. Its consolidated hosted manual acceptance is deferred by the user until the end of Phase 18, before any subsequent phase. This is not an official operational acceptance.

- Branch: `feature/post-defense-redevelopment`.
- Authoritative baseline: `0a47af37a78692244772174b31ad5da76460458f`.
- Phase 14: user-reported guarded local regression 272 Pest tests, 8,324 assertions; 46 staged files, no migrations or dependency changes. Railway active deployment `4f1af72c-5689-40b4-9d8a-09d95fd346c6` SUCCESS (2026-12-15 Asia/Manila). /up, /, /login HTTP 200. Startup read-only preflight: 26 migrations, 14 private references, 1 verified active administrator, 0 queued jobs. Email mode enabled, scoped worker launched; startup did not test provider delivery. The repeated Phase 14 install/commit guard correctly rejected an already-advanced HEAD.
- Phase 13 manual smoke tests passed, but they are not Phase 14 acceptance. Actual camera, PDF fidelity, accessibility, browser/email clients and large parallel workloads remain to be exercised.
- Production: Railway Apache Docker, Supabase PostgreSQL, private volume, Laravel 13/PHP 8.5, React/Inertia, Tailwind, Brevo API. Phase 12 sender authorization and controlled password reset inbox receipt were confirmed; delivery webhook receipt was not established.
- Keep `MRITCONG_PUBLIC_ACCESS=true`, credentials, TLS, volume and cutoff `2026-12-05T22:57:28Z`. Dedicated delivery uses the actual eligible recipient derived from the workflow. No `MRITCONG_QA_RECIPIENTS` at any phase or normal future edition operation. Generic mailer remains array; reserved example/test domains are blocked in production.
- Entry attendance only; historical snack data remains, snack operations disabled.

## Phase 15 candidate

Analytics, reporting and performance: shared current-occupant facts for attendance/evaluation/certificates, one grouped registration stage aggregate, distinct one-row-per-registration reference reports, allow-listed column selection for CSV/XLSX/print, dashboard slicer continuity and per-status drill-down, competition dashboard filter export (authorized committee only), removal of per-entry two-query export pattern, admin scanner shortcut removed. No new migrations, dependencies, live email or production variables. Existing report limits retained. See PHASE15-REPORT-ACCEPTANCE.md.

The candidate was built against a sanitized reconstruction of Phase 14; modified baseline files are checked against the exact GitHub revision. Full committed local source (including .npmrc and binary fixtures) remains authoritative. The builder does not have PHP/Composer/PostgreSQL/TypeScript dependencies or Windows PowerShell; runtime regressions and build are mandatory local installation gates, not claimed as passed. Expected 282 Pest tests (150 unit, 132 integration), subject to actual runner output.

User's additional requirements are tracked in REQUIREMENTS.md and ROADMAP.md. Those not implemented in this candidate must be resolved or explicitly acknowledged before Phase 18 manual acceptance.
