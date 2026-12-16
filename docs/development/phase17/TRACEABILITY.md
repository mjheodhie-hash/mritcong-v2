# Requirements traceability and release gaps
Implemented refers to Phase 16 source and its passed local gate, not manual hosted acceptance. Pending rows are not waived. Parent requirements remain authoritative.

| ID | Requirement | Implementation / test evidence | Remaining |
|---|---|---|---|
| R01 | Ordinary edition, editable host, ordinal, one current publication, single Philippine congress date | CongressEditionController, CongressLifecycleTest, single-day migration | A01, A05 |
| R02 | Participant/personnel notice, initial agree before collection, final confirm/acknowledge | AgreementCheck, Blade agreement-link, acknowledgment endpoints, ConfigurationVersioningTest, EvaluationWorkflowTest | A06, A07 |
| R03 | No homepage policy, linked dialog on form | PublicHomeController, PublicHomeTest | A02, A06 |
| R04 | Individual/bulk separate and competition per event | PublicHomeController and registration controllers | A02, A08, A09, A14 |
| R05 | Conditional fields, required marks, errors, disabled submit | ParticipantDetails, ChoiceField, public views, final_agreement validation | A07–A10 |
| R06 | Repeat representative email, distinct reference, detect duplicate attendee emails | BulkRoster/IndividualRegistration; R4 same-representative regression | A09, A10, A27 |
| R07 | Eight-column roster, school/address inherited, individual confirmation/QR | BulkRoster, IndividualRegistration, CongressDelivery, BulkRegistrationTest | A09, A13, A24 |
| R08 | Competition approved attendee, separate payment/roster, specific rejection | CompetitionController, CongressDelivery, eligibility/rejection regression | A14–A16, A23–A24 |
| R09 | Same-role committee audit only, admin whole history | AuditLogController, PersonnelSecurityTest | A04 |
| R10 | Reason for additions/changes/replacements, not routine configuration | Existing staff-assisted encoding, revision/correction/substitution tests; Phase 18 pending/on-hold same-fee competition amendment candidate | A11, A12, A31–A33, G01 |
| R11 | Admin no scanner shortcut; role workspaces | AppSidebar, DashboardController, permissions | A03, A17 |
| R12 | Counts match filtered dashboard/report/export print; exact pending references, columns/scope | CongressReportController, Phase 15 reports and projection tests | A18–A20 |
| R13 | Responsive minimal UI, dialogs, accessibility, no redundancy | Phase 14 presentation, record-list and workflow scripts | A21–A22 |
| R14 | Entry day only, no walk-ins, retired snack operations, physical scanner | IndividualAttendance, attendance tests, device recovery | A05, A17 |
| R15 | Shared evaluation/email, private/revocable certificates | EvaluationController, CertificateController, EvaluationWorkflowTest | A22, A25 |
| R16 | Public access and role security, session and succession | PublicHomeTest, PersonnelSecurityTest; three HTTP 200 checks | A02–A04, A26 |
| R17 | Brevo workflow-derived recipients with no QA allowlist | EmailOutboxTest, configuration and startup record | A23–A24 |
| R18 | Historical data, backup/recovery and failure handling | Triggers, versioning, guarded schema restoration | A27–A30 |

## Open decisions / release blockers
| ID | Gap | Before official release |
|---|---|---|
| G01 | Phase 18 candidate supports pending/on-hold same-fee amendments; approved-entry reopening and changed-fee reconciliation not implemented | Verify A31–A33 and owner accepts limitation or commissions separately designed reconciliation. Do not mark complete solely because pending edits exist. |
| G02 | Real browser/device, accessibility, QR, PDF, inbox | Execute relevant rows with evidence. |
| G03 | Parallel HTTP and real workload | Isolated capacity/duplicate/approval races and load ramp; record correctness and measurements. |
| G04 | Backup completeness and isolated restore | Authorized DB and volume backup, matching key custody, restore; record actual recovery time/point. |
| G05 | Current provider authorization and actual delivery | Read-only sender check; authorized controlled actual eligible email if permitted. No manual recipient allowlist or synthetic production account. |
| G06 | Legacy roster/history and old role ambiguity | Verify historical records readable and authorized. Never relabel ambiguous role or change cutoff. |

### Phase 17 proposed competition change design (historical; Phase 18 implements the limited pending/on-hold scope)
- Agree which statuses permit correction, additions or replacement: pending/on-hold before review vs approved. No archived/closed edits by default. Require current-edition Competition Committee actor, expected revision, meaningful reason and applicable evidence.
- Preserve old member, policy, fees and review history. Link replacement to verified approved current attendee identity and correct event/coach role. Validate cardinality, duplicates, eligibility, capacity and documents. Changed fee/eligibility invalidates review and requires fresh independent reconciliation. Never transfer another person's payment/attendance/QR/certificate.
- Transactionally lock entry, roster, relevant approved occupants and payment state; reject stale revision or competing approval. Record actor and before/after/reason/timestamp, with authorized history and redacted general audit.
- Recipient-facing notifications use current version and verified workflow recipient with operational delivery safeguards. Never re-send old internal rejection notes; no recipient allowlist.
- Tests: authorized pending correction/add/replacement, approval invalidation and reconciliation, wrong role/event/edition, duplicate/ineligible member, bounds/stale/replay, archive rejection, payment/document/storage rollback, audit scope, correct headcount, outbox idempotency. Confirm actual UX and implementation with owner before source/schema changes.

See [Phase 18 release gate](../phase18/RELEASE-GATE.md) for the actual scope. Use normal reject/re-register process for unreviewed entries where appropriate; approved entries require separate authorized handling. No direct database edits to simulate replacement.
