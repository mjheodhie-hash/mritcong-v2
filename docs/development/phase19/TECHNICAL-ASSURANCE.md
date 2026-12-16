# Phase 19 — test-only technical assurance

The owner requested that consolidated manual acceptance be the last activity after remaining development and technical checks. This candidate records the actual Phase 18 results and adds two isolated integration regressions; it does not change the deployed application, database migrations, configuration, dependencies or email behavior.

## Verified Phase 18 baseline (owner terminal evidence)
- Commit: 67e4fec32680eeae3062d1c14934113ac0da557d; branch feature/post-defense-redevelopment; local and remote synchronized.
- Actual local suite: 150 unit (1,547 assertions), 136 integration (7,503 assertions), 286 total / 9,050 assertions. 37 compiled Blade views; build/types, standalone startup/workflow/report/email/provider/policy scripts, record-list (8) and presentation (27) regressions passed. 26-migration upgraded isolated schema verified; original 13-migration empty baseline restored.
- Railway active deployment 503b1d0b-b286-4ce5-ada7-9f1ecf965738 SUCCESS 2026-12-16 19:05:13 +08:00, public /up, /, /login HTTP 200. Read-only startup preflight: 26 migrations, 14 private references, 1 verified active administrator, 0 queued jobs. Public access enabled; scoped worker launched.
- Read-only Brevo sender check PASS: configured sender active, no message sent. Actual final-decision inbox delivery is not established by that check.
- Owner entered the guarded release confirmation; specific consistent backup inventory, restoration evidence and custody details have not been independently supplied. Do not claim verified recovery.

## New isolated automated assurance
1. A bounded sequential service workload through IndividualRegistration (300 unique synthetic free individual attendees; no direct record cloning). The test exercises idempotent ticket replay at 150, normalized duplicate-email refusal before full capacity, 301st registration refusal, unique references, exact reservation/participant/fee counts, no QR/payment/receipt/email side effects, dashboard count and all six paginated 50-row reference pages against complete CSV. It records elapsed, median and p95 service duration and peak process memory as local diagnostic observations, not acceptance thresholds or production load capacity. Synthetic service tickets deliberately bypass HTTP email verification; earlier HTTP cases test that gate. All mail/queue fake, DB transactions and local identity safety gate remain in force.
2. Simulated receipt-storage failure at the private disk adapter after registration/member insertion: refusal, no committed records/counter increment, cleanup call, same-ticket retry with restored isolated fake disk, receipt hash and one file/claim. No provider calls. This simulates storage API failure and does not prove real disk/volume outage handling.
3. Run whole existing guarded suite, including independent DB-backed session lock contention, payment/roster guards, migration rollback and isolation, frontend checks. Expected 150 unit + 138 integration = 288 Pest cases; actual result is pending the user's run. No new production code and no push/deployment required for this test-only package. Store the tests and evidence permanently at final consolidation; any eventual push may trigger Railway normally, so coordinate release separately.

## Remaining gates (do not mark passed from this package)
- Physical parallel HTTP / distinct session capacity/approval/replacement and load testing remains a separate isolated exercise. Sequential workload results are not proof of concurrency, hardware throughput, 5,000-attendee capacity, or production SLA. Existing separate-connection DB cache lock test confirms the lock primitive alone.
- Actual storage outage/network/provider rate-limit behavior, real device/accessibility/scanner, issued PDF fidelity, final inbox rendering, historical records and group testing remain in consolidated acceptance. Existing captured/fake mail and validation tests do not certify live inbox delivery.
- G01 owner selected a separate controlled reopening and payment reconciliation design. See [proposed design](APPROVED-COMPETITION-AMENDMENT-DESIGN.md); not implemented, organizer policy decisions still required. Preserve payments, QR, identities, historical and audit records; no direct SQL mutation.
- G04 authorized consistent DB/private-volume backup and isolated offline recovery: record timestamp, source revision, inventory/hash, custodian, recovery point/time and comparison of migration/table/reference/file counts without exposing credentials/real data. See [Operations](../phase17/OPERATIONS.md). Do not restore over production. Prior acknowledgement is not independent recovery evidence.
- No host variable changes, recipient allowlist, production synthetic records, production load, migration, queue drain, real sending or access-mode changes. Keep MRITCONG_PUBLIC_ACCESS=true and existing operational Brevo.
- The [33-scenario matrix](../phase17/PHASE18-ACCEPTANCE.md) remains unexecuted until consolidated manual verification at the very end. Owner approval afterward; no blanket sign-off.

## Actual new test/backup evidence (fill after execution)
| Check | Status | Evidence |
|---|---|---|
| Guarded package and full regression | NOT RUN | actual tests, assertions, schema restore, frontend |
| Sequential service workload and report parity | NOT RUN | actual local metrics, count/assertion output |
| Simulated receipt failure and retry | NOT RUN | assertions and clean fixture isolation |
| Authorized DB backup | NOT independently verified | restricted backup date, count, hash |
| Authorized private volume backup | NOT independently verified | restricted manifest/date/hash |
| Isolated backup recovery | NOT independently verified | recovery time/point/count/reference comparison |
| G01 owner direction | DESIGN SELECTED | separate reopening/reconciliation; organizer details and implementation pending |
| Manual A01–A33 | NOT RUN | final matrix, actual evidence |
