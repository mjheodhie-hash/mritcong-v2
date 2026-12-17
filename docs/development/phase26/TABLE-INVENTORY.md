# Phase 26 physical table inventory

Candidate schema: 56 public base tables after migrations, including 7 Laravel infrastructure tables. Catalog verification occurs during isolated and hosted startup. No unused rows are silently discarded.

## Event, people and configuration (9)

| Table | Purpose |
|---|---|
| `congress_editions` | One congress per edition; current-edition status and date. |
| `institutions` | Institution directory shared across editions. |
| `edition_memberships` | Personnel roles assigned per edition. |
| `edition_settings` | Published registration settings and preserved rules. |
| `branding_versions` | Published theme/palette and email presentation settings. |
| `edition_institutions` | Eligibility decisions per settings version. |
| `edition_payment_methods` | Configured payment destinations. |
| `edition_schedule_items` | Congress program items. |
| `users` | Personnel accounts and authentication. |

## Registration, identity and payment (13)

| Table | Purpose |
|---|---|
| `registrations` | Individual or bulk submission and price snapshot. |
| `participants` | Attendee slots, contact information and personal bulk proof. |
| `attendee_identities` | Immutable congress attendee ID per occupant version. |
| `registration_counters` | Concurrency-safe reference sequences. |
| `registration_email_verifications` | Email proof for registration, evaluation and tracking. |
| `registration_files` | Receipts and supporting evidence references. |
| `participant_revisions` | Roster and occupant change evidence. |
| `registration_policy_acknowledgments` | Applicable registration terms and acknowledgment evidence. |
| `payment_claims` | Submitted congress payment claim. |
| `payment_transactions` | Independently verified transaction. |
| `payment_allocations` | Verified congress payment allocated to submission. |
| `participant_access_credentials` | Scoped personal verification/access links. |
| `representative_access_credentials` | Scoped roster representative access. |

## Competitions (9)

| Table | Purpose |
|---|---|
| `competitions` | Configured competition categories. |
| `competition_versions` | Published rules, pricing, requirements. |
| `competition_registrations` | Competition submissions and review. |
| `competition_members` | Roster, existing attendee identity FK, legacy code history. |
| `competition_submissions` | Competition documents, links, receipts and authorization. |
| `competition_payment_claims` | Submitted competition payment claims. |
| `competition_payment_allocations` | Verified competition payment allocations. |
| `competition_policy_acknowledgments` | Competition agreement evidence. |
| `competition_amendments` | Approved-entry reopening, amendments and payment reconciliation. |

## Attendance (3)

| Table | Purpose |
|---|---|
| `qr_credentials` | Scoped personal and group attendance credentials. |
| `attendance_scan_requests` | Idempotent scan or manual request evidence. |
| `attendance_records` | Attendee presence and corrections. |

## Evaluation and certificates (8)

| Table | Purpose |
|---|---|
| `evaluation_versions` | Published evaluation form. |
| `evaluation_question_groups` | Question sections. |
| `evaluation_questions` | Question definitions and types. |
| `evaluation_submissions` | Verified attendee response and certificate delivery proof. |
| `evaluation_answers` | Answers against published questions. |
| `evaluation_access_extensions` | Authorized evaluation access exception. |
| `certificate_templates` | Published layout/template and source files. |
| `certificates` | Issued/revoked certificate and proof. |

## Security, email and audit (7)

| Table | Purpose |
|---|---|
| `committee_invitations` | Authorized committee activation and invitation evidence. |
| `privacy_policies` | Published participant/personnel privacy content. |
| `privacy_acknowledgments` | Versioned consent evidence. |
| `audit_logs` | Role-scoped action and reason history. |
| `email_template_versions` | Published email message templates. |
| `email_messages` | Durable outbox and recipient-specific delivery state. |
| `email_delivery_attempts` | Provider attempt and outcome records. |

## Laravel infrastructure (7)

| Table | Purpose |
|---|---|
| `cache` | Database cache. |
| `cache_locks` | Atomic cache locks. |
| `sessions` | Database-backed personnel/guest sessions. |
| `jobs` | Dedicated queued operational delivery jobs. |
| `failed_jobs` | Failed job evidence. |
| `password_reset_tokens` | Personnel password reset token broker. |
| `migrations` | Applied migration ledger. |
