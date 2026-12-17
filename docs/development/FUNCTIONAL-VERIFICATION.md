# Phase 13 functional verification matrix

This is a source-based review and consolidated acceptance plan, not a record of executed end-to-end browser tests. Phase 12 regression is historical evidence. Phase 13 offline cases are verified; framework/database/browser cases need execution. Existing tests named below must all rerun. Use TEST ONLY records and .invalid addresses with fake mail in an isolated environment. Do not perform mutations, create real mail, or test destructive operations on production.

| Module | Existing test/source coverage | Phase 13 acceptance scenarios |
|---|---|---|
| Congress lifecycle | CongressLifecycleTest, ConfigurationVersioningTest | Create valid edition; reject missing/duplicate data; archive and publish, stale revision conflict, one current edition, no history overwrite. |
| Fees, payments and institutions | ConfigurationVersioningTest, IndividualRegistrationTest, BulkRegistrationTest | Valid fee/free fee, early bird boundary and combined discount, invalid method, missing/incorrect evidence, QR privacy, duplicate reference, active school eligibility. |
| Privacy | IndividualRegistrationTest, PersonnelAuthPresentationTest, CongressLifecycleTest | Explicit acknowledgment, reject stale/missing consent; different personnel policy; historical versions preserved. |
| Individual | IndividualRegistrationTest | Valid registration, malformed token, missing contact, wrong email/code, deadline expiry, retry, duplicate, capacity, approval, rejection, no walk-ins. |
| Bulk | BulkRegistrationTest | Valid CSV/XLSX; invalid headers/cells/formula/duplicate email, invalid phone, stale preview, capacity and each attendee identity; representative scope; bad file. |
| Review and corrections | IndividualRegistrationTest, BulkRegistrationTest, EvaluationWorkflowTest | Correct same person vs replacement, stale revision and invalid data, approved attendee distinction, revoke old credentials, preserve history, no duplicate ticket send. |
| Competition | BulkRegistrationTest (competition datasets), ConfigurationVersioningTest | Eligibility, coach variants, documents, duplicate team/members, invalid contact, unauthorized role, version changes, fees; no extra attendee headcount. |
| Tracking | IndividualRegistrationTest, RegistrationTrackingController | Valid verified lookup, reject wrong code, stale privacy, cross-email disclosure, payment resubmission only when allowed, no stale session writes. |
| Attendance | IndividualRegistrationTest, BulkRegistrationTest, ConfigurationVersioningTest | Valid entry scan, invalid/revoked QR, wrong day, repeat scan idempotence, manual evidence, unauthorized scanner. Retired checkpoint requests rejected; Phase 24 R2 adds migration verification for absent retired schema, intact attendance history, and refusal when old records exist. Camera/browser permission is manual. |
| Evaluation | EvaluationWorkflowTest, EvaluationEmailAccess | Shared page, correct verified email with approved checked-in attendee; unregistered/ambiguous/old occupant rejected; stale policy, invalid typed answers, duplicate submission. |
| Certificates | EvaluationWorkflowTest, CertificateController, ConfigurationVersioningTest | Eligible issue and verify, unauthorized download, revoked or stale identity, invalid artwork, missing files and retry without duplicate issuance; real PDF/image visual acceptance pending. |
| Personnel and role access | CommitteeInvitationTest, PersonnelSecurityTest, PersonnelAuthPresentationTest | Invitation expiry/single-use, mismatch/weak passwords, recovery, invalid role, unauthorized workspace, succession, archived account and session invalidation. |
| Mail | EmailOutboxTest, BrevoSenderCheckTest, HostedStartupConfigurationTest | Valid authorized delivery, fake HTTP unauthorized/timeout/ambiguous responses, stale cutoff, missing timestamp, budget and duplicate protections. Operational recipients never require QA allowlist. |
| Dashboard, reports, exports | PersonnelSecurityTest, EvaluationWorkflowTest, CongressReportController, record-list script | Correct headcount vs registrations, scope, filters, selection, exact exported data, no other-edition/private info, cap behavior. Performance deferred. |
| Appearance/audit | ConfigurationVersioningTest, PublicHomeTest | Publish safe branding, versioned templates, visibility only after publication, escaped content, redacted audit, role isolation. Browser layout deferred. |
| Public home and deployment | PublicHomeTest, HostedStartupConfigurationTest, ConnectionSmokeTest | Public homepage, no guest personnel workspace, previous history, startup failure and database identity guard, existing public access unchanged. |

## New checks in this candidate

- 29 standalone/Pest cases for token types, phone characters/length/digits and lifetime boundaries.
- Existing integration tests expanded for malformed roster/competition phone and operational mail with irrelevant legacy QA recipients, missing creation timestamps and authorized outbox delivery.
- Five new integration test methods: malformed registration ticket, challenge closure during transaction scope, guest route authorization, route lock and safe timeout response contract, independent PostgreSQL cache lock contention.
- Existing duplicate/authorization/rollback/fake-provider regression must remain green. No migration/dependency update.

## Manual and parallel acceptance (pending)

1. In isolated local/staging with fake mail, configure a synthetic future edition, complete all three role paths and a participant's journey from privacy to registration, approval, entry, evaluation and certificate. Verify role-specific UI and audit history, including all invalid paths listed above.
2. Use two browser tabs in the same session: overlap restart, verification request, preview and submit. Expect serialized execution or controlled 409; no duplicate record or stale authorization. With separate sessions, overlap final capacity slot, same payment reference, approval vs replacement, repeated entry, evaluation and issuance. Assert one valid committed outcome, consistent counts and preserved history. The automated cache-lock test is not a substitute for these full HTTP races.
3. Simulate mail timeout and non-success, unavailable storage, missing artifact and invalid upload using isolated fakes; expect safe rejection, intact previous records, no secret disclosure, and no duplicate or unsafe retry. Verify successful recovery. Never interrupt production infrastructure for this test.
4. Verify actual camera permissions and QR scan, PDF and image certificate placement, mobile/tablet/desktop layout, keyboard accessibility and error recovery. Use synthetic data and no live delivery. Record device/browser, expected/actual result and issue.
5. After approved deployment, run only nonmutating public smoke checks and authorized personnel read-only checks on production; record exact deployment and commit. Any live email test must be separately authorized, single controlled recipient. Do not open registrations or create new test editions to satisfy this checklist.

Record PASS/FAIL/NOT RUN for every row with evidence. Phase 13 is not operational certification until the remaining gates are evaluated. Later phases address UI polish, export scalability, load and source cleanup.

## Phase 13 execution evidence

User reported 264 passing Pest cases, 8,306 assertions, 36 compiled Blade templates, frontend build/types, session lock test and original schema restoration; 14 nondestructive hosted checks passed. Synchronized at `0acf47b`; new active deployment `8c0cb4c0-5bd2-4a3e-8a2e-5b46f39a6ca1` SUCCESS, HTTP 200 on `/up`, `/`, `/login`. The isolated real browser/device, PDF and parallel HTTP acceptance scenarios above remain pending. Phase 14 introduces additional UI changes; see UI-WORKFLOW-ACCEPTANCE.md.
