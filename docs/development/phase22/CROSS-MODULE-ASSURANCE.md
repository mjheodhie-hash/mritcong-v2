# Phase 22 — Cross-module workflow assurance

## Baseline and scope

Phase 21 R2 was committed locally at `9729e8fdb4adb50829f2ab164add5bb9476aaff2` on `feature/post-defense-redevelopment`. The reported clean branch is ahead three commits of the remote Phase 18 checkpoint `67e4fec32680eeae3062d1c14934113ac0da557d`. The production service remains at the previously verified Phase 18 deployment; Phase 20's additive migration has not been released. The owner deferred production maintenance and backup/recovery to continue local work and requested that manual acceptance be the final step.

This package extends existing integration tests and documentation only. No business rules, routes, role permissions, migrations, dependencies, mail configuration, live data, or user-interface changes. All test identities and payment evidence are synthetic. No actual provider requests or emails are made by the new assertions.

## Cross-module regression matrix

| Existing scenario extended | New required assertions |
| --- | --- |
| Approved free competition replacement | Pending and effective decisions do not change congress registrations, participants, participant history, attendee IDs, QR/access credentials, stored receipt bytes, registration payment claims/allocations/transactions, acknowledgments, attendance, evaluation or certificates. Effective competition list and CSV include the replacement only; the old competition identity stays in historical records. |
| Approved paid competition addition | Same isolation, with the original and added contestant both effective, and due/verified competition totals both PHP 251.00. No change to congress payment amounts/records. |
| Declined supplemental claim | Prior effective roster and PHP 125.50 due/verified remain unchanged in list and export, and the original pending reconciliation hold and decision protections are preserved. |
| All three amendment scenarios | The three separately approved congress attendees (including an attendee removed from the competition or not on its final roster) retain their original QR tickets. On congress day, competition staff receive 403 for each scan; registration staff record each person once, replay returns the original response, a new request for an already-recorded attendee preserves the first time. Canonical report totals progress from 3 approved / 0 present to 3 approved / 3 present, with 0 evaluated and 0 issued. No registration-side mutation other than attendance records. |
| Three existing evaluation/delivery modes | Canonical reporting facts independently reflect attendance, submission, certificate issuance (automatic or authorized manual), then revocation without reducing approved attendance or evaluation counts. A revoked certificate disappears from the issued attendee list and issued report export, and the attendee appears under pending/not issued. |

The effective competition CSV is parsed and compared to the management list's reference, exact member display including competition-specific IDs, status and amounts. Expected current member IDs/names come from the independently selected fixture participants. The full previous suite, including the Phase 21 eight-worker service race and its guarded cleanup, remains mandatory. No new Pest data-provider cases are added; expect 150 unit and 141 integration tests (291 total) with additional assertions whose actual count is determined at runtime.

## Guard and evidence

The installer exports the exact committed Phase 21 source to a fresh temporary directory, verifies old/new file SHA-256, locked dependencies, 11 committed CSV and required binary fixtures, and all 27 migration files. It requires the existing dedicated test user and database at 127.0.0.1:55432; no production credentials or actual records. The original clean 13-migration/55-table baseline must pass before the upgrade. Runs all offline scripts, PHP lint, unit suite, Blade lint, integration suite on 27 migrations/60 tables, concurrency probe, exact schema/fixture check and original guarded restoration, frontend build/types and JS regressions. Stages only the manifest paths after every command succeeds. No recovery switch is needed: Phase 21 R2 already recovered the fixture. If the baseline is not clean, stop and inspect; do not reset or recover by force.

Builder: exact prior manifest hashes verified for all modified paths; patch apply / whitespace / byte-integrity checks performed. PHP, Composer, PostgreSQL and PowerShell execution are unavailable in the package builder. The new tests have not yet run; the owner's successful guarded local result is the required evidence. Do not treat this candidate as passed until then.

## Remaining gates

This is cross-module test coverage, not a new production feature or proof of every possible workflow. No browser/device, physical scanner, real inbox, external provider/volume fault, parallel bulk or amendment decision contention, throughput, accessibility or operational backup validation is established by these tests. Existing known issues remain open. Before any accumulated Phase 20+ production release, separately coordinate the migration with authorized consistent backups and isolated recovery evidence or an explicitly chosen safer scope; don't silently bypass production safeguards. Preserve public access and operational Brevo without requiring MRITCONG_QA_RECIPIENTS. Final consolidated manual verification and owner sign-off remain the last acceptance gate.

## Actual Phase 22 result

Owner reported 150 unit/1,547 and 141 integration/8,923 assertions (291/10,470 total, +302 since Phase 21); all six extended amendment/evaluation cases, the original three concurrent service batches/eight workers, exact fixture cleanup and trigger-state parity, original 13/55 schema restoration, frontend build/types and 8/27 presentation checks passed. Nine manifest paths verified and committed locally at `e5f1fd9647a88bec9047bbc295428cb9d0297d37`; clean branch ahead four, no push/deployment/production migration. This supersedes the pending runtime statements above.
