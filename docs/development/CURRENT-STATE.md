# Current development state

Phase 12 is completed and synchronized according to the supplied December 15, 2026 installation and hosted reports. Phase 13 is a source candidate until the guarded installer and acceptance gates pass.

- Branch: `feature/post-defense-redevelopment`.
- Authoritative baseline: `e3eb83fb58d65a5c357807fc4b0f87dc61b1bd78`.
- Phase 12: 230 automated tests, 8,168 assertions, 58 standalone startup checks, 36 compiled Blade views, frontend build/types and 8 record-list checks passed. Isolated test schema restored to 13 migrations and 55 tables, no retained records. Temporary full schema has 26 migrations and 59 tables.
- Production: Railway Apache Docker, Supabase PostgreSQL, private volume, Laravel 13/PHP 8.5, React/Inertia, Tailwind, Brevo API. Initial Phase 12 deployment `8f42ee57-d821-4b29-891e-42e857673101` succeeded; later public deployment succeeded (exact later ID not supplied). HTTP 200 for homepage and /up after synchronization; 28 configuration checks and 8 public-access checks passed. Sender authorized, password reset email received in inbox and recorded accepted in 4 seconds, one attempt. No delivery webhook receipt was established.
- Keep `MRITCONG_PUBLIC_ACCESS=true`, existing credentials, TLS, volume and cutoff `2026-12-05T22:57:28Z`. Operational Brevo recipients come from authorized workflows; no `MRITCONG_QA_RECIPIENTS` required now or at Phase 18.
- Current attendance supports entry only. Historical snack data is retained; disabled snack operations are not defects to re-enable implicitly.

## Phase 13 candidate

Shared token/phone/lifetime checks; public challenge scope rechecked under edition lock; registration/evaluation/tracking session serialization; safe 409 lock timeout response; no-store registration forms; invalid/missing message time rejection; enhanced guest, stale challenge and database lock regression. No database migration, dependency or hosted environment changes. See FUNCTIONAL-VERIFICATION.md for coverage and outstanding acceptance. Standalone 29 input and 58 startup cases passed in the package-building environment. Full Laravel/Pest/Blade/TypeScript, database contention and browser execution remain pending. Record actual results and new commit/deployment IDs before closing the phase.
