# Current development state

Updated 2026-12-15 (Philippine time). Phase 12 is a source candidate, not an installed or deployed release.

## Authoritative baseline

- Project: MRITCONG-v2; branch `feature/post-defense-redevelopment`.
- Baseline commit `c2b683c3baec3972e787ba704d2332f49eee4b5a` (Phase 11).
- Reported Phase 11 regression: 34 unit + 126 integration tests; 7,878 assertions; 36 compiled Blade views, frontend build and type checking passed.
- Production schema: 26 migrations, 59 public tables in the verified isolated test equivalent. The actual production ledger remains subject to hosted preflight.
- Stack: Laravel 13 / PHP 8.5, React/Inertia, Tailwind, Vite Plus, Supabase PostgreSQL, Railway Apache Docker, attached private volume, Brevo transactional API and dedicated database queue.
- Previously active deployment `0f7bb581-0d0d-49cc-b4e9-7e26ee051631` reported HTTP 200 after restart. Replacement deployments failed generic mail/queue preflight. Not a fresh health check.
- The active container lacked both `BREVO_API_KEY` and `MRITCONG_MAIL_NOT_BEFORE` in SSH, PHP user and PID 1; Railway dashboard shows both configured and pending changes. The worker was not detected. The exact failed condition in replacement containers is not established.
- Keep `MRITCONG_PUBLIC_ACCESS=false`, existing APP_KEY, TLS settings, volume, migration ledger and original cutoff `2026-12-05T22:57:28Z`. Never copy credentials into documentation.

## Phase 12 changes

Named configuration failures; expected mail mode and raw/resolved environment consistency; consistent privilege drop and HOME for preflight/worker; explicit read-only sender check; configuration regression and fake HTTP sender tests. No migration, dependencies, UI or outbox behavior changed. The package does not automatically deploy or send mail.

## Verification

Standalone matrix: 58 cases passed in PHP 8.4. PHP 8.5 + vendor + local PostgreSQL integration and frontend checks must pass via the guarded installer. Hosted sender verification and controlled workflow evidence are pending. Update this file in a subsequent commit with actual results and new commit/deployment IDs; do not fabricate a successful result.
