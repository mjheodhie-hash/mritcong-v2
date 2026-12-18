# Consolidated requirements baseline

This is a working record of prior decisions and observed Phase 12 scope, not a claim that all user-facing paths are fully verified. Changes in future phases require explicit decisions and regression coverage.

- One ordinary congress edition creation workflow; editable host, stable generated slug, one current published edition, historical settings preserved. One Philippine congress date; entry attendance restricted to that date; QR check-in records attendance only; no snack claim table or checkpoint-specific column remains after guarded removal of empty retired schema. Preserve genuine attendance and immutable history. Separate pre-congress activities do not extend it.
- Individual, bulk and competition registration with shared participant privacy acknowledgment before collecting information; separate personnel privacy notice; historical accepted versions preserved. No walk-ins; documented authorized committee encoding is not a walk-in. Registration deadlines/capacity and discounts are enforced, and payment evidence is independently verified. Keep payment provider order and QR support, without exposing routine active/inactive controls.
- Registration submissions, approved attendees and physical attendance are distinct. Bulk roster members each have their own identity, email and QR. Competition memberships do not add attendance headcount. Preserve replacement history and revoke obsolete identity credentials; no blind transfer of certificates/attendance.
- Institution, email, contact, role and structured education data; clear field-specific validation and duplicate checks. Current roster template and supported upload formats are defined in source and tests; verify the actual public template rather than reintroducing older four-column layouts.
- Shared evaluation access with verified email and required privacy acknowledgment; configurable questionnaire; certificate eligibility and verification, PDF/image artwork, private storage and safe generation.
- Administrator, Registration Committee and Competition Committee have separate authorization and workspaces. One active administrator; safe succession/recovery, invitation expiry and session invalidation. Automatic audit records, no secrets in logs; preserve meaningful rejection/hold/exception reasons and sensitive-action verification.
- Role dashboards, school/institution individual vs bulk counts, filters, sortable tables, column visibility, selected and full filtered exports. Review limits and performance before raising them.
- Simple familiar language, responsive layout, contrast, accessible controls and consistent navigation; no unnecessary steps, technical version labels or duplicate controls.
- Operational mail is Brevo via the dedicated queue; generic Laravel mail remains `array`. No public QA workflow; isolated local testing is retained, including legacy policy regression where it protects historical scope. Never send synthetic data to actual recipients. Never move the cutoff backwards.
- Consolidated phase-level packages, guarded tests before staging, and verified deployment; no production resets or implicit migrations.

- Official operation, new editions, personnel invitations, and attendee email delivery never require a manual recipient list or updating `MRITCONG_QA_RECIPIENTS`. Keep the production workflow-derived recipient checks, cutoff, rolling budget, current-edition guard and deduplication; retain synthetic offline tests.
- Public access remains enabled for group review, while authentication and permissions remain mandatory for personnel. Do not execute synthetic write tests on the public production service.

## Interface acceptance

- Check all roles and public pages at 320/390, 768, 1024, 1440 and 1920 CSS pixels, plus keyboard and 200% zoom. Prevent whole-page horizontal scrolling; data grids may scroll in labeled regions. Preserve clear selection scope and counts rather than treating page selection as all matching rows.
- Retain meaningful confirmations for irreversible or security-sensitive actions. Local formatting and camera preview must not mutate production records. Live camera operation must be explicitly started, stop when leaving the page or hiding it, and support permission/device recovery.
- Certificate preview is a browser estimate; verify generated PDF with synthetic long and short names. Preserve artwork version, QR position, actual font metrics and authorization.
- Branded email HTML must preserve mandatory messages, private URL fragments, attachments, version history, plain-text fallback, sender/recipient authorization and no-repeat guards. A default message must not require loading a remote image. Do not introduce a manual recipient list.

## Additional user requirements (Phase 14 handover, before Phase 15)

- Participant Terms and Privacy Notice: one guest-facing linked acceptance at the end of individual, bulk, event-specific competition registration and evaluation. No redundant public navigation or standalone public privacy marketing page. Use an accessible dialog, like personnel acceptance; keep full text, separate personnel notice, explicit acknowledgement/version history, backend enforcement and avoid saving data or performing final submission before agreement. Disable submit while unchecked, show required red marks with non-color semantics, enable/require role-dependent fields only as applicable. The existing early privacy gate must not be removed without a safe redesign for temporary data handling, email verification, uploads and consent.
- Role-scoped audit: Administrator sees all personnel activities; each committee sees only records of its own committee (not the other committee or Administrator). Apply server-side restrictions to search, detail and exports, preserve actor/history even if assignments change. Require meaningful reasons for committee additions/replacements/corrections in existing individual, bulk, competition and attendee rosters, store actor/before/after/reason. Do not add reason prompts to ordinary configuration edits or new public submissions.
- Admin navigation must not advertise the attendance scanner (operational registration committee function). Use dedicated dashboards, reports, permissions, and appropriate modals; avoid redundant buttons, text and duplicate paths.
- Public competition section separate from individual/bulk, event cards generated from published configuration with each event's rules, availability and action. Explain all listed competition participants must be approved congress attendees; wait for individual/bulk confirmation. Committee validates roster and competition payment, rejects ineligible entries with specific useful reason and operational email to authorized recipient, never exposing unrelated records. No approval before eligibility checks.
- Bulk contact/representative email may repeat for separate roster submissions within one edition; each submission has distinct reference/payment/status. Roster members have separate own actual emails. Normalize and detect duplicates within file and across approved/pending individual and bulk attendee records under same edition, including concurrency. Never leak other people's private registration info during public preview; use neutral row errors. Do not treat identical names alone as duplicate identities. Preserve eligibility and capacity checks and version history.
- Every approved active bulk attendee must receive individual confirmation/own QR, in addition to authorized representative confirmation (existing CongressDelivery::ticket/personalTicket paths; regression must preserve this). Institution and institution address inherited by all members from the registration snapshot. Per-attendee workbook columns must mirror the individual registration identity/contact/role/structured education fields; education level, program/strand and year level are independently optional free-text values for every role (reporting only); require Other role detail. Preserve reading historical four-column evidence; new public submissions need deliberate migration of template validation and synthetic fixture coverage, not silent loss of history.
- Reports: same units and filter predicates for dashboard counts, report rows and print/download. Explicit distinct registration references vs participant rows; selectable columns, all matching/current page/selected scope; status/type/institution/role/attendance/evaluation/certificate filters. Keep zero/empty cases, data minimization, permission boundaries, formula protection, and fixed limits. Competition entries not additional attendees. Performance evidence from synthetic volumes and parallel testing, never production fixtures.
- Host remains publicly accessible through phases; preserve live Brevo, valid operational recipients independent of any QA list, existing cutover and attempt budget. Consolidated hosted manual verification after Phase 18 before next phase.

Phase 15 addresses reporting and the redundant admin scanner shortcut. All remaining new workflow and access requests above are part of Phase 16–18 acceptance; do not claim they are already implemented.

Phase 16 candidate implementation mapping: see PHASE16-WORKFLOW-ACCEPTANCE.md. Keep the initial valid, versioned acknowledgment before sending email/uploading roster and the final linked confirmation before submission. Committee audit role filters must fail closed for historical ambiguous staff activity, and all public competition links must be per eligible event. Do not introduce mutable competition roster editing without explicit approval and version/evidence/payment safeguards. Continue to carry these requirements to Phase 17 and 18.

Consent wording (Phase 16 revision): initial guest agreement reads “I agree to the Terms and Privacy Notice.” Final guest submission reads “I confirm…” followed by an affirmation of the submitted details or readiness of evaluation answers, and “acknowledge the Terms and Privacy Notice.” Keep both server-enforced, linked to current applicable policies, with authority/distribution separately attested where necessary. Do not add another standalone public notice.

## Phase 17 traceability and acceptance

[Requirements traceability](phase17/TRACEABILITY.md) maps the requested workflows to Phase 16 source/automated evidence and the remaining acceptance rows, including the initial "I agree" vs final "I confirm… acknowledge" distinction. User-approved scope for any in-place competition roster changes remains a release decision; do not claim it is implemented. [Phase 18 acceptance](phase17/PHASE18-ACCEPTANCE.md) records evidence per scenario; avoid synthetic production writes and fake live email.

## Phase 18 candidate scope
Controlled current-edition pending/on-hold competition roster additions/replacements require same-institution approved attendees, unchanged payable amount, current privacy acknowledgment evidence, reason, confirmation, stale-revision prevention, append-only history and fresh review. No ordinary config reason prompt. Approved-entry reopening and payment-changing amendments remain explicit restricted scope; do not certify that workflow as implemented. Retain all earlier guest/privacy/audit/report/bulk/email requirements and verify with A01–A33.

## Phase 23 refinement — pending approved competition amendment reservation

A confirmed congress attendee proposed in a pending amendment cannot be claimed by another entry or pending/on-hold roster correction for that competition. Enforce within the existing current-edition transaction lock, after active-eligibility/duplicate checks; do not rely on a previously issued entry code. Pending proposal is not effective; final approval converts to normal active membership, rejection releases only the pending reservation; independent active membership and financial reconciliation restrictions still apply. Other competition events are unaffected. Keep distinct congress/competition identities, accurate effective reports, original QR and payment histories. Explain refusals in plain language without exposing another team's proposal or staff reason.

Phase 25: use each confirmed contestant and coach’s current ATT-IND/ATT-BLK congress attendee ID on competition registration. Require role, roster, eligibility, authority and payment review. Do not expose public attendee lookup.

- Phase 25 R2: see [workflow and design refinement](phase25/WORKFLOW-AND-DESIGN-REFINEMENT.md) for the consolidated UI, attendee ID, consent, demonstration phone repair and acceptance requirements.

- Phase 25 R4: consolidated UI, roster import and attendee ID corrections plus implemented independent bulk member verification candidate. See [workflow](phase25/WORKFLOW-AND-DESIGN-REFINEMENT.md), [verification](phase25/BULK-MEMBER-VERIFICATION.md) and [ERD](phase25/BULK-MEMBER-VERIFICATION-ERD.md). Exact Phase 24 base; 29 candidate migrations; full isolated runtime and final hosted acceptance pending.

## Phase 26 — database consolidation

Retain existing rules, historical records, attendance-only QR, independent bulk proof, privacy, audit and operational Brevo. No new separate competition personal code, only existing congress attendee ID; preserve historical membership codes and separate submission references.


## Phase 27 — final usability

Keep search/filter controls compact and keyboard accessible, the “All” option selectable, and public registration distinct from per-event competitions. Preserve existing authorization and workflows.


## Phase 29

Public website must offer evaluation, certificate verification and registration tracking via consistent navigation. Admin can edit current edition metadata and reschedule safely; appearance preview uses actual homepage layout; table highlights include sticky columns and shared controls use accessible feedback.
