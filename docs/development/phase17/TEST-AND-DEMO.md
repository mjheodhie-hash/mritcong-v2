# Testing evidence and demonstration guide

## Evidence record (actual user-reported results)
| Run | Result |
|---|---|
| Phase 13 | 264 Pest cases, 8,306 assertions; 14 hosted smoke checks |
| Phase 14 | 272 Pest cases, 8,324 assertions; deployment SUCCESS, /up / /login HTTP 200 |
| Phase 15 | 282 Pest cases, 8,667 assertions; deployment SUCCESS |
| Phase 16 R2 | 150 unit passed (1,547 assertions); compiled Blade lint failed before schema upgrade; not accepted |
| Phase 16 R3 | 150 unit passed; all 37 compiled Blade views passed; 133 integration passed/1 failed (7,240 assertions); database restored; not accepted |
| Phase 16 R4 | 150 unit passed/1,547 assertions; 134 integration passed/7,253 assertions; 284 total/8,800 assertions; Blade 37, isolated 13-migration restore, frontend build/types, JS checks passed |
| Phase 16 deployment | 36af4914f3b49ed5c00bbd2ef475d15c76b11c45 synchronized; Railway 675c4cfd-02f1-4c4a-86fb-d0fd6466b2c6 SUCCESS; startup 26 migrations, 14 private references, 1 verified active admin, 0 queued jobs; /up / /login HTTP 200; scoped mail config and worker enabled |

Additional R4 standalone regressions: 58 startup, 29 workflow input, 11 report projection, 8 email presentation, offline Brevo transport and legacy restricted mail policy; JS 8 record-list and 27 workflow-presentation cases. Standalone/JS numbers are not added to Pest totals. Actual captured output is authoritative. No real email or production records were used for local checks. Phase 17 documents verification only; application runtime unchanged.

## Test mapping
| Suite / path | Behavior covered |
|---|---|
| tests/Unit/HostedStartupConfigurationTest, BrevoSenderCheckTest, BrevoSendBudgetTest | startup configuration, sender and budget |
| tests/Unit/WorkflowInputTest, RegistrationBusinessRulesTest | malformed inputs and business rules |
| tests/Unit/ReportColumnsTest, EmailPresentationTest, EmailTemplatePlacementTest, EvaluationMatrixTest, EvaluationTextAnswerTest | column projection, email content, typed evaluation fields |
| tests/Integration/IndividualRegistrationTest, BulkRegistrationTest | initial/final consent, eligibility windows, receipt, roster schema, repeats, approval, duplicate/capacity, current occupant, competition workflow, reporting |
| tests/Integration/ConfigurationVersioningTest, CongressLifecycleTest | publication versions and archive history/edition |
| tests/Integration/PersonnelSecurityTest, PersonnelAuthPresentationTest, CommitteeInvitationTest | permissions, invite/recovery, sessions, scoped audit |
| tests/Integration/EvaluationWorkflowTest | verified shared access, questions, certificates, delivery, reports |
| tests/Integration/EmailOutboxTest | fake transport, scoped queue, dedup, budget, failure/recovery |
| tests/Integration/PublicHomeTest, FunctionalBoundaryTest | published projection, unauthorized routes, session locks |
| tests/Integration/SessionLockContentionTest, ConnectionSmokeTest, RegistrationMigrationRollbackTest | cache-lock contention, local safety, rollback |
| scripts/verify-* | offline standalone and frontend verification |

Only infer coverage from assertions, not test file names alone. Sequential stale preview is not real simultaneous HTTP load. Actual manual checks remain in [acceptance matrix](PHASE18-ACCEPTANCE.md).

## Safe synthetic inputs
Committed fixture directory: tests/Integration/fixtures/synthetic-rosters. Original 11 synthetic CSV hashes were checked in the Phase 16 installer; five valid bulk files each have 30 members; invalid variants include missing email/mobile, duplicate email and wrong student year. All are fictional, labelled TEST ONLY, using example.invalid. Individual/competition reference CSVs are manual references, not upload templates. 150 competition links refer to participants, not another 150 unique attendees. Use the actual committed fixture folder; do not substitute invented binary files to satisfy checksum checks.

Example valid two-person roster (copy to a CSV only in isolated testing):
```csv
FULL NAME,ACTIVE EMAIL ADDRESS,ROLE,ACTIVE MOBILE NUMBER,EDUCATION LEVEL,PROGRAM / STRAND,YEAR LEVEL,OTHER ROLE DETAILS
TEST ONLY Student,student-demo@example.invalid,Student,09123456789,undergraduate,BS Information Technology,1st Year,
TEST ONLY Faculty,faculty-demo@example.invalid,Faculty,09123456780,,,,
```
The mobile numbers are format-only test placeholders; no SMS/calls. Use local captured fake mail and test harness for code verification; never attempt to receive real messages at example.invalid. Re-download from actual form to ensure current headers. A separate example roster can reuse representative email with distinct member addresses. Mutate one column per negative test to check field-specific response; no real records. Use test-generated PDF/image receipt (UploadedFile::fake) or document labelled TEST ONLY, no real banking screenshot. Use synthetic certificate art without personal signatures.

## Demonstration preparation (not a hosted production script)
- Arrange safe isolated future/test congress with actual workflow settings, no production mail or operational credentials; use appropriately verified test roles and captured proofs only. No fabricated production QA edition, no recipient allowlist. For congress-day tests set controlled clock or isolated date; do not alter production clock.
- Configure one current published edition, organizer-approved sample participant/terms and personnel notices, one institution, zero-fee test then paid/evidence scenario if needed, two roles, sample event, evaluation questionnaire and sample certificate art.
- Prepare distinct fake recipients and sample reference, one valid/one invalid roster, one reviewable fake receipt, one eligible attendee QR, one ineligible participant, and two browser sessions. Verify sample files are safe and no live provider access.
- For a live defense using production, restrict to nondestructive public views and authorized read-only personnel screens. Use pre-captured isolated demo evidence for mutations, edge cases, email and scan. Hide names, addresses, tokens, actual payments and secrets.

## Suggested reviewer / demo sequence (7–10 minutes)
1. **Purpose (30 s):** demonstrate public homepage, separately configured individual/bulk and competition options; explain confirmed attendee vs registration reference.
2. **Administration (60 s):** show edition controls, versioned policies, committee-specific permissions and dashboards; explain privacy and history.
3. **Guest flow (90 s):** show initial consent modal, captured email code in isolated test, conditional fields, final confirmation toggle, valid/invalid roster upload and duplicate check. Explain repeat representative allowed but attendee duplicates rejected.
4. **Review and competition (90 s):** show pending payment independent verification, correct free workflow, roster eligibility and specific rejection guidance; show approved attendee identity/personal ticket. Explain in-place competition changes are not implemented.
5. **Attendance and post-event (60 s):** isolated camera/QR entry, repeated scan no duplicate, evaluation shared email, certificate eligibility and private download. Do not claim successful physical scanning unless tested.
6. **Reports and security (60 s):** matching filters/reference vs attendee export, audit scopes and required reason for corrections; show no admin scan shortcut.
7. **Tests and limitations (45 s):** report actual 284/8,800, deployment health, remaining Phase 18 checks and recovery requirement. Invite questions.

## Reviewer questions and short answers
- Why two checkboxes? Initial agreement before processing personal data; final confirmation of accuracy or readiness. Both enforced on server.
- Why not match people by name? Names repeat. Normalize attendee email, preserve occupant history and use scoped identifiers.
- Why not approve by uploaded receipt alone? Receipt is a claim; personnel independently verify payment, amount and roster.
- Why separate competition registration? Approved congress attendee eligibility, separate roster/payment/mechanics; no double-counted attendee.
- Why not all roles see audit? Least privilege. Admin sees all, committee sees own role/current edition, ambiguous historical records only admin.
- Why queues? Delivery runs asynchronously with scoped authorized recipients, attempt budget/deduplication and safe uncertainty handling; accepted is not proof of arrival.
- Why no QA recipient list? Operational recipient identity determined from actual approved workflow; synthetic tests use fake mail.
- Why not run real writes on public production to show a pass? Preserve history, avoid false attendance/payments and accidental actual email; demonstrate write behavior in isolated environment.
- Does health check prove full readiness? No. Physical device, concurrent requests, storage restoration and actual controlled mail acceptance still need evidence.
