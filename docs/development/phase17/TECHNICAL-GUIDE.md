# Technical system guide

## 1. Purpose and boundaries
MRITCONG-v2 supports planning and publishing a congress edition, individual/bulk attendance registration and separate competition registration, independent payment review, congress-day entry attendance, post-event evaluation and certificates, scoped reports and personnel administration. It reduces repetitive manual tasks while preserving the organizer's decision-making authority. It does not process money or independently authenticate bank receipts; authorized personnel review evidence and reconcile payments. It is not a general event ticket marketplace, payment gateway, walk-in system or public personnel directory.

### Actors and responsibilities
- **Guest:** views published information, agrees to participant Terms and Privacy Notice before personal data transfer, verifies email, submits and tracks registrations, participates in evaluation, obtains eligible certificates.
- **Administrator:** one active system administrator; publishes editions and linked settings, assigns/revokes personnel, reviews reports and audit history. Authorized administrative and reconciliation functions are not equivalent to the registration committee's scanner.
- **Registration Committee:** current-edition attendee registration, permitted review/payment actions, documented staff-assisted exceptions and corrections, entry scanner, evaluation/certificate support and scoped reports.
- **Competition Committee:** current-edition competition review, verified eligible roster, separate evidence/payment, confirmed attendee IDs, competition exports and own-role audit. Not a substitute for congress attendance approval.
- **Service worker:** handles eligible queued messages; it is not a personnel role.

## 2. Technology and deployment
| Layer | Implemented technology | Responsibility |
|---|---|---|
| Browser | React 19, Inertia 3, Tailwind 4, Vite Plus; Blade on selected public/security flows | Responsive views, accessible controls, forms and JS scanner |
| App | Laravel 13, PHP 8.5, Fortify, Wayfinder | Routes, validation, authentication, policy decisions, transaction coordination |
| DB | PostgreSQL; Supabase hosted via verified TLS, PostgreSQL 19 local integration | Relational state/history, scoped queries, row locks, constraints, triggers |
| Jobs/cache/session | database drivers | Dedicated queue, cache locks, revocable sessions |
| Storage | Laravel private filesystem, Railway volume at storage/app/private | Restricted receipts, rosters, templates, generated documents |
| Mail | Brevo API, scoped queue mritcong-mail, generic mailer array | Operational verification/notification without manual recipient allowlist |
| Hosting | Railway Docker Apache (prefork), one public URL | Health endpoint and guarded startup |
| Testing | Pest 5, PHP lint, compiled Blade lint, Node regression scripts, Vite build/tsc | Isolated unit and PostgreSQL integration regression |
| Source | Git + GitHub, branch feature/post-defense-redevelopment | Guarded reviewed commits and automatic deployment |

Exact locked dependency versions are in composer.lock and package-lock.json. The legacy Resend library and some restricted QA regressions remain in the codebase; they are not the current provider workflow. Do not delete safeguards or historical readers based on a package name.

The editable diagram includes architecture and domain ERD pages; see [data reference](DATABASE-REFERENCE.md). Flow: browser over HTTPS → Apache/Laravel routing → middleware/policies/service → PostgreSQL and private file operations → response; eligible notifications enter an outbox and are dispatched by the worker to Brevo. Provider acceptance is not delivery confirmation. Browser clients never need the database password or Brevo key.

## 3. Code organization
| Location | Responsibility |
|---|---|
| routes/web.php, routes/participant-registration.php | Public and role-authorized route families; additional route files for administration/personnel |
| app/Http/Controllers | Validate request/session/authorization, render or redirect, delegate durable actions |
| app/Services | Domain workflows, privacy and eligibility, roster parser, transaction boundaries, reporting, security and delivery |
| app/Models, app/Enums | Object mapping and domain enums |
| resources/js/pages, layouts, components | Inertia views, shared dialog/notice, navigation, selection and chart presentation |
| resources/views/public, shared | Blade public access, competition/evaluation/tracking pages and shared agreement link |
| database/migrations | Authoritative schema, constraints, triggers and historical evolution |
| tests/Unit, tests/Integration, scripts/verify-* | Automated regressions including isolated data guard |
| deploy/start.sh, deploy/preflight.php, Dockerfile | Guarded runtime startup and image construction |
| config/* | Read-only configuration definitions; live secrets supplied privately in environment |

### Route and module map (selected entry points; not a complete API inventory)
| Path | Module / valid scope |
|---|---|
| / | Published landing page; no guest data or personnel policies |
| /register/individual, /register/bulk, /register/competition | Guest registration flows; stateful agreement/email/preview/submit endpoints |
| /track-registration | Verify agreement and email, own reference/status and allowed receipt resubmission |
| /evaluation | Shared verified email flow; group legacy access separately protected |
| /certificate/verify, /certificate/download | Public verification with restricted projection; personal download via authorized access |
| /login, /dashboard | Personnel login and role workspace |
| /admin/congress-editions | Admin edition, scoped program/configuration, privacy, branding, evaluation, contest and certificate publication |
| /admin/registration-privacy, /admin/personnel, /admin/committee-invitations | Admin settings and authorized personnel workflows |
| /manage/registrations, /manage/attendee-status | Authorized registration and current occupant views |
| /manage/attendance | Entry scanner and manual lookup; current congress day and permitted personnel |
| /manage/competitions | Current competition workspace, access credentials, payment/evidence review |
| /manage/evaluation, /manage/certificates | Authorized evaluation and certificate support; publishing restricted |
| /manage/reports | Authorized report views and csv/xlsx/print |
| /admin/audit-logs, /manage/audit-logs | All admin audit history vs current-edition same committee history |

Never infer access from the path or sidebar alone. Server-side permission checks, current edition, request ownership, record scope and action-specific checks control every mutation/download. Some administrator pages allow read-only review but restrict operational actions.

## 4. Core workflows and invariants
### Edition and configuration
An ordinary edition has one official congress_date (Asia/Manila), capacity, editable host, generated slug and draft/published/archived lifecycle. One current published edition. Published settings/branding/competition/evaluation/certificate and privacy documents are versioned. Publication is an administrator action; routine configuration changes do not require a new correction reason. Pre-congress schedules do not extend entry attendance; retired snack operations remain disabled.

### Consent, email and registration
Initial agreement precedes email verification and roster upload. The linked modal uses sanitized, readable policy content. The final checkbox separately confirms accuracy/readiness and acknowledges the Terms and Privacy Notice; no unchecked final submit. Policy revision/ticket, email proof, current window, capacity, validation and authorization are rechecked server-side. Personnel privacy is independent. Bulk/competition representative authority and distribution are separately recorded; representative agreement does not imply every member personally consented.

Individual creates one submission/slot. Bulk creates one submission holding multiple roster slots, each with their own email and structured identity. Representative email can be reused for distinct rosters; attendee email uniqueness is checked case-normalized within/across active pending, on-hold and approved records in the same edition. Duplicate preview and stale preview rechecked under edition lock. School and address snapshot inherited. No leaked details of other people's records. Same name alone is not proof of duplicate identity.

New roster uploads require all eight template headers, supported CSV/TSV/TXT/XLSX/ODS; one template definition, with XLSX/CSV downloads. Student level and year plus applicable program/strand required; Other role detail required, irrelevant education blank. Historical older evidence stays readable. File type, content, formula-like cells, size and rows checked. Never treat a renamed extension as proof of safe content.

Positive paid registrations require a selected method and valid private receipt, pending independent reconciliation; zero-fee registrations reject stale payment data/receipts. Fees and discounts calculated from published version and roster, not trust to client. Approved attendees get individual identities and personal QR; bulk representative communication is separate. On-hold and rejected are not approved. Competition does not add attendance headcount.

### Review, changes and attendance
RegistrationReviewController and IndividualRegistration implement transactions, validation and review. Staff-assisted encoding is an authorized documented exception, not walk-in access. Substitution and profile correction preserve history, require reasons/evidence where applicable, revoke obsolete credentials, and use current occupant version. Registration reference identifies the submission; a separate attendee code identifies an approved current occupant. Do not transfer attendance/certificate from old occupant.

Entry scans require valid scoped QR, approved active attendee and correct official Philippine date; duplicate scan/idempotency preserves the first recorded attendance. Group roster QR does not automatically prove every member present. Manual search/mark is guarded. Physical camera behavior depends on device and permissions; no scanning outside entry day. A pending network request may complete; inspect recorded status before retrying.

### Competition
A configured event has its own registration card/rules/window and separate fee. Applicants wait for congress attendee approval. Competition roster fields use each eligible current congress attendee’s existing ID; eligible individual no-coach path may prefill the ID from verified email. Validate member/coach rules, capacity, additional questions, documents and payment. Recheck at approval; if eligibility changed, return row positions and a specific recipient-facing rejection reason (or on hold). Notification is issued only if allowed by published settings and operational guard. Current implementation does not allow a general post-submission competition member edit; use documented reject/re-register as appropriate. See the explicit gap and proposed design in [traceability](TRACEABILITY.md).

### Evaluation and certificates
Single shared evaluation link, participant notice, verified registered email and eligible attendance/approval/access rules. Questionnaire versions preserve old questions and answers. Final explicit acknowledgment, required ratings/fields and configured constraints; repeated submissions rejected or controlled by existing workflow. Certificate eligibility depends on current approved attendee, attendance, evaluation and published template policy. Preferred print name is distinct from registered identity. Additional certificate delivery address needs verification; no silent change to registration email. Files private, verify minimal status, revoke with authorized confirmation. Actual artwork rendering and PDF typography must be manually checked.

### Reports and audit
One registration reference is not one attendee. Current approved occupant facts drive attendance/evaluation/certificates; competition entry/members separate. Same filtered predicates for report/dashboard drill down, CSV/XLSX/print, explicit scope and columns; limits 50 selected IDs, 2,000 print, 10,000 XLSX retained. Export caps are not proof of performance. Administrator audit sees all; committees see authorized current-edition same committee activity only. Historical ambiguous role is admin-only; never infer from current assignment. General audit list excludes raw sensitive reasons/snapshots; authorized change history preserves them.

## 5. Security and reliability decisions
- Verified accounts, session generation and revocation, Argon2id password hashing, secure cookies; never expose keys, tokens or raw audit/outbox payloads.
- Role and edition gates, CSRF/form validation, bounded session locks/rate limits, transaction and DB constraints. Real cross-session load and failure tests remain required.
- Private file authorization and validation; public projections minimize personal records. No production screenshots containing sensitive data in the handover.
- Outbox uses workflow-derived authorized recipients, published notification settings, delivery cutoff and provider attempt budget; status transitions/deduplication and uncertain transport failures avoid unsafe automatic duplicate retries.
- Setup or deployment never resets existing production or applies unknown migrations. Backups and recovery must be authorized, verified and tested separately.

## 6. Maintenance boundaries
The 26 checked migrations, actual Git commit and isolated test schema are authoritative, not a diagram. See [operational runbook](OPERATIONS.md) and [acceptance matrix](PHASE18-ACCEPTANCE.md). The documentation candidate changes no app logic. User tests have verified 284 cases and 8,800 assertions, not all possible HTTP races, live devices or delivery. Official release depends on Phase 18 evidence.
