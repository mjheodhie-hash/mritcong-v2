> Historical Phase 17 schema snapshot. Phase 24 R2 supersedes the snack table and checkpoint column, if empty, and adds competition amendments. See [current release](../phase24/REVISED-RELEASE.md). The accompanying Phase 17 diagram also represents this historical checkpoint.

# Database reference and editable ERD

Baseline: 26 repository migrations at Phase 16. The following is a source-derived inventory of **58 explicitly created tables** (plus Laravel-managed migrations ledger). It is not a live schema introspection or a claim about the exact count of all Supabase schemas. The diagrams group entities by domain, show selected intra-domain declared foreign-key relationships and use child → parent arrows. Some foreign keys are optional or composite, and multiple columns/constraints may connect the same pair; arrows do not assert precise cardinality. Cross-domain and self relationships are listed below. PostgreSQL schema, checks, indexes, triggers and complete migration code are authoritative. Diagram nodes show primary keys and role, not all columns.

Open [MRITCONG-v2-Diagrams.drawio](MRITCONG-v2-Diagrams.drawio) in diagrams.net. The first two pages are architecture and workflow; subsequent pages group the database entities. Logical application associations (e.g., session user identifier) are not necessarily SQL foreign keys.

## Personnel and policy

| Table | Key | Purpose | Declared FK columns → referenced table (source extraction) | Created in migration |
|---|---|---|---|---|
| users | id (PK) | Personnel identity and account state | — | 0001_01_01_000000_create_users_table.php |
| edition_memberships | id (PK) | Edition-specific role assignments | user_id → users; congress_edition_id → congress_editions; assigned_by → users | 2026_12_01_153043_create_mritcong_core_foundation.php |
| committee_invitations | id (PK) | Invitation and revocation history | congress_edition_id → congress_editions; invited_by → users; accepted_by → users; revoked_by → users | 2026_12_01_153705_create_mritcong_security_foundation.php |
| privacy_policies | id (PK) | Versioned notice | congress_edition_id → congress_editions; created_by → users; published_by → users | 2026_12_01_153705_create_mritcong_security_foundation.php |
| privacy_acknowledgments | id (PK) | Recorded agreement evidence | privacy_policy_id → privacy_policies; user_id → users; congress_edition_id → congress_editions; recorded_by → users | 2026_12_01_153705_create_mritcong_security_foundation.php |
| audit_logs | id (PK) | Recorded actor actions | congress_edition_id → congress_editions; actor_user_id → users | 2026_12_01_153705_create_mritcong_security_foundation.php |
| congress_editions | id (PK) | Event edition and official date | — | 2026_12_01_153043_create_mritcong_core_foundation.php |

## Edition configuration

| Table | Key | Purpose | Declared FK columns → referenced table (source extraction) | Created in migration |
|---|---|---|---|---|
| institutions | id (PK) | Institution directory | — | 2026_12_01_153043_create_mritcong_core_foundation.php |
| branding_versions | id (PK) | Published visual configuration | congress_edition_id → congress_editions; created_by → users; published_by → users | 2026_12_01_154443_create_mritcong_configuration_foundation.php |
| edition_settings | id (PK) | Versioned event settings | congress_edition_id → congress_editions; created_by → users; published_by → users | 2026_12_01_154443_create_mritcong_configuration_foundation.php |
| edition_payment_methods | id (PK) | Versioned payment instructions | edition_setting_id → edition_settings | 2026_12_01_154443_create_mritcong_configuration_foundation.php |
| edition_schedule_items | id (PK) | Program schedule | edition_setting_id → edition_settings | 2026_12_01_154443_create_mritcong_configuration_foundation.php |
| edition_institutions | id (PK) | Edition institution eligibility | edition_setting_id → edition_settings; institution_id → institutions | 2026_12_01_154443_create_mritcong_configuration_foundation.php |

## Registration and payment

| Table | Key | Purpose | Declared FK columns → referenced table (source extraction) | Created in migration |
|---|---|---|---|---|
| registration_counters | kind (PK) | Submission reference sequencing | — | 2026_12_01_155517_create_mritcong_registration_foundation.php |
| registrations | id (PK) | Individual or bulk submission | congress_edition_id → congress_editions; edition_setting_id, congress_edition_id → edition_settings; institution_id → institutions; encoded_by → users; reviewed_by → users | 2026_12_01_155517_create_mritcong_registration_foundation.php |
| participants | id (PK) | Roster slot/current occupant | registration_id → registrations; withdrawn_by → users | 2026_12_01_155517_create_mritcong_registration_foundation.php |
| registration_files | id (PK) | Private file metadata | registration_id → registrations; uploaded_by → users | 2026_12_01_155517_create_mritcong_registration_foundation.php |
| participant_revisions | id (PK) | Versioned occupant changes | participant_id, registration_id → participants; changed_by → users; evidence_file_id, registration_id → registration_files | 2026_12_01_155517_create_mritcong_registration_foundation.php |
| payment_claims | id (PK) | Submitted receipt claim | registration_id → registrations; edition_payment_method_id → edition_payment_methods; receipt_file_id, registration_id → registration_files; previous_claim_id, registration_id → payment_claims; reviewed_by → users | 2026_12_01_155517_create_mritcong_registration_foundation.php |
| payment_transactions | id (PK) | Verified transaction | congress_edition_id → congress_editions; edition_payment_method_id → edition_payment_methods; verified_by → users; voided_by → users | 2026_12_01_155517_create_mritcong_registration_foundation.php |
| payment_allocations | id (PK) | Amount allocated to submission | congress_edition_id → congress_editions; payment_transaction_id, congress_edition_id → payment_transactions; registration_id, congress_edition_id → registrations; payment_claim_id, registration_id → payment_claims; allocated_by → users; reversed_by → users | 2026_12_01_155517_create_mritcong_registration_foundation.php |
| registration_policy_acknowledgments | id (PK) | Accepted registration rules | registration_id, edition_setting_id → registrations; evidence_file_id, registration_id → registration_files; recorded_by → users | 2026_12_01_155517_create_mritcong_registration_foundation.php |
| registration_email_verifications | ticket_key (PK) | Version-bound mailbox challenge | congress_edition_id → congress_editions; email_template_version_id → email_template_versions; participant_id → participants; tracking_policy_id → privacy_policies | 2026_12_06_110000_create_registration_email_verifications.php |
| attendee_identities | id (PK), unique participant_id + occupant_version | Approved occupant identifier | participant_id → participants | 2026_12_13_040000_create_attendee_identities.php |

## Entry and access

| Table | Key | Purpose | Declared FK columns → referenced table (source extraction) | Created in migration |
|---|---|---|---|---|
| qr_credentials | id (PK) | Scoped QR credential | registration_id, congress_edition_id → registrations; participant_id, registration_id → participants; issued_by → users; revoked_by → users | 2026_12_01_160044_create_mritcong_attendance_foundation.php |
| participant_access_credentials | id (PK) | Private participant access | participant_id, registration_id → participants; issued_by → users; revoked_by → users | 2026_12_01_160044_create_mritcong_attendance_foundation.php |
| representative_access_credentials | id (PK) | Private group representative access | registration_id → registrations; issued_by → users; revoked_by → users | 2026_12_01_160044_create_mritcong_attendance_foundation.php |
| attendance_scan_requests | id (PK) | Idempotent scan request | congress_edition_id → congress_editions; actor_user_id → users | 2026_12_01_160044_create_mritcong_attendance_foundation.php |
| attendance_records | id (PK) | Entry record/current occupant | registration_id, congress_edition_id → registrations; participant_id, registration_id → participants; qr_credential_id, registration_id → qr_credentials; scan_request_id, congress_edition_id → attendance_scan_requests; recorded_by → users; voided_by → users | 2026_12_01_160044_create_mritcong_attendance_foundation.php |
| snack_claims | id (PK) | Retired snack claim history | registration_id, congress_edition_id → registrations; participant_id, registration_id → participants; qr_credential_id, registration_id → qr_credentials; scan_request_id, congress_edition_id, checkpoint → attendance_scan_requests; recorded_by → users; voided_by → users | 2026_12_13_120000_create_snack_claims.php |

## Competition

| Table | Key | Purpose | Declared FK columns → referenced table (source extraction) | Created in migration |
|---|---|---|---|---|
| competitions | id (PK) | Event definition | congress_edition_id → congress_editions | 2026_12_01_161643_create_mritcong_competition_foundation.php |
| competition_versions | id (PK) | Published mechanics/settings | congress_edition_id → congress_editions; competition_id, congress_edition_id → competitions; created_by → users; published_by → users | 2026_12_01_161643_create_mritcong_competition_foundation.php |
| competition_registrations | id (PK) | Competition entry | congress_edition_id → congress_editions; competition_version_id, competition_id, congress_edition_id → competition_versions; edition_setting_id, congress_edition_id → edition_settings; institution_id → institutions; encoded_by → users; reviewed_by → users | 2026_12_01_161643_create_mritcong_competition_foundation.php |
| competition_members | id (PK) | Approved attendee membership | competition_registration_id, congress_edition_id → competition_registrations; participant_id, registration_id → participants; registration_id, congress_edition_id → registrations; added_by → users; removed_by → users | 2026_12_01_161643_create_mritcong_competition_foundation.php |
| competition_submissions | id (PK) | Private supporting submissions | competition_registration_id → competition_registrations; reviewed_by → users; uploaded_by → users | 2026_12_01_161643_create_mritcong_competition_foundation.php |
| competition_payment_claims | id (PK) | Separate competition receipt claim | competition_registration_id → competition_registrations; edition_payment_method_id → edition_payment_methods; receipt_submission_id, competition_registration_id → competition_submissions; previous_claim_id, competition_registration_id → competition_payment_claims; reviewed_by → users | 2026_12_01_161643_create_mritcong_competition_foundation.php |
| competition_payment_allocations | id (PK) | Verified competition allocation | congress_edition_id → congress_editions; payment_transaction_id, congress_edition_id → payment_transactions; competition_registration_id, congress_edition_id → competition_registrations; competition_payment_claim_id, competition_registration_id → competition_payment_claims; allocated_by → users; reversed_by → users | 2026_12_01_161643_create_mritcong_competition_foundation.php |
| competition_policy_acknowledgments | id (PK) | Accepted competition rules | competition_registration_id, competition_version_id → competition_registrations; evidence_submission_id, competition_registration_id → competition_submissions; recorded_by → users | 2026_12_01_161643_create_mritcong_competition_foundation.php |
| competition_attendee_identities | id (PK), unique competition_member_id | Approved competition member identity | competition_member_id → competition_members; attendee_identity_id → attendee_identities | 2026_12_13_040000_create_attendee_identities.php |

## Evaluation and certificates

| Table | Key | Purpose | Declared FK columns → referenced table (source extraction) | Created in migration |
|---|---|---|---|---|
| evaluation_versions | id (PK) | Versioned questionnaire | congress_edition_id → congress_editions; created_by → users; published_by → users | 2026_12_01_162137_create_mritcong_evaluation_certificate_foundation.php |
| evaluation_question_groups | id (PK) | Question section | evaluation_version_id → evaluation_versions | 2026_12_01_162137_create_mritcong_evaluation_certificate_foundation.php |
| evaluation_questions | id (PK) | Configured question | evaluation_version_id → evaluation_versions; evaluation_question_group_id, evaluation_version_id → evaluation_question_groups | 2026_12_01_162137_create_mritcong_evaluation_certificate_foundation.php |
| evaluation_access_extensions | id (PK) | Controlled access exception | registration_id, congress_edition_id → registrations; participant_id, registration_id → participants; evaluation_version_id, congress_edition_id → evaluation_versions; granted_by → users; revoked_by → users | 2026_12_01_162137_create_mritcong_evaluation_certificate_foundation.php |
| evaluation_submissions | id (PK) | Response submission/current occupant | registration_id, congress_edition_id → registrations; participant_id, registration_id → participants; attendance_record_id, participant_id, registration_id, occupant_version → attendance_records; evaluation_version_id, congress_edition_id → evaluation_versions; participant_access_credential_id, participant_id, registration_id, occupant_version → participant_access_credentials; evaluation_access_extension_id, participant_id, registration_id, occupant_version, evaluation_version_id → evaluation_access_extensions; voided_by → users | 2026_12_01_162137_create_mritcong_evaluation_certificate_foundation.php |
| evaluation_answers | id (PK) | Answer per question | evaluation_submission_id, evaluation_version_id → evaluation_submissions; evaluation_question_id, evaluation_version_id → evaluation_questions | 2026_12_01_162137_create_mritcong_evaluation_certificate_foundation.php |
| certificate_templates | id (PK) | Versioned artwork/layout | congress_edition_id → congress_editions; created_by → users; published_by → users | 2026_12_01_162137_create_mritcong_evaluation_certificate_foundation.php |
| certificates | id (PK) | Generated document/current occupant | registration_id, congress_edition_id → registrations; participant_id, registration_id → participants; evaluation_submission_id, participant_id, registration_id, occupant_version → evaluation_submissions; certificate_template_id, congress_edition_id → certificate_templates; requested_by → users; revoked_by → users | 2026_12_01_162137_create_mritcong_evaluation_certificate_foundation.php |

## Message delivery

| Table | Key | Purpose | Declared FK columns → referenced table (source extraction) | Created in migration |
|---|---|---|---|---|
| email_template_versions | id (PK) | Versioned message templates | congress_edition_id → congress_editions; created_by → users; published_by → users | 2026_12_01_162726_create_mritcong_email_foundation.php |
| email_messages | id (PK) | Scoped encrypted outbox | congress_edition_id → congress_editions; email_template_version_id → email_template_versions; branding_version_id → branding_versions; registration_id, congress_edition_id → registrations; participant_id, registration_id → participants; competition_registration_id, congress_edition_id → competition_registrations; committee_invitation_id → committee_invitations; recipient_user_id → users; certificate_id → certificates; qr_credential_id → qr_credentials; participant_access_credential_id → participant_access_credentials; representative_access_credential_id → representative_access_credentials; requested_by → users; resend_of_id → email_messages | 2026_12_01_162726_create_mritcong_email_foundation.php |
| email_attachments | id (PK) | Private attachment metadata | email_message_id → email_messages | 2026_12_01_162726_create_mritcong_email_foundation.php |
| email_delivery_attempts | id (PK) | Provider attempt history | email_message_id → email_messages | 2026_12_01_162726_create_mritcong_email_foundation.php |

## Framework infrastructure

| Table | Key | Purpose | Declared FK columns → referenced table (source extraction) | Created in migration |
|---|---|---|---|---|
| password_reset_tokens | email (PK) | Reset token storage | — | 0001_01_01_000000_create_users_table.php |
| sessions | id (PK) | Database session storage | — | 0001_01_01_000000_create_users_table.php |
| cache | key (PK) | Database cache | — | 0001_01_01_000001_create_cache_table.php |
| cache_locks | key (PK) | Database cache locks | — | 0001_01_01_000001_create_cache_table.php |
| jobs | id (PK) | Queue jobs | — | 0001_01_01_000002_create_jobs_table.php |
| job_batches | id (PK) | Batch metadata | — | 0001_01_01_000002_create_jobs_table.php |
| failed_jobs | id (PK) | Failed jobs | — | 0001_01_01_000002_create_jobs_table.php |

## Important state, key and field evolution

- congress_editions: current flag, status, edition_number, congress_date, legacy_date_range. Earlier start/end fields removed by single-day migration; ambiguous historic ranges retained. edition_settings retains legacy_attendance_window; separate attendance window columns removed. Later automatic_registration field controls published availability.
- users: account_type, is_active, session_generation, email verification and two-factor columns. Partial unique active administrator rule; memberships are edition-scoped. Historical actor roles remain recorded.
- registrations: unique submission public_id/reference_code, status, institution/address snapshot, contact/representative, count, amount in centavos and pricing/settings snapshot. participants: slot ID, normalized identity, email/contact, status, occupant_version, structured education level/program/year and role_detail. Participant revisions preserve reason/evidence. attendee_identities unique (participant_id, occupant_version); approval trigger generates attendee code. No extra headcount from competition identity.
- payment claims are not verified transactions; allocations reconcile transaction amounts to submission or competition entry. Free slot rules permit zero fee without payment detail. Private files store metadata; matching file bytes live in private volume.
- qr_credentials/access credentials and attendance records bind registration/participant/current occupant; participant QR support evolved for bulk. Entry scans use request identity and first accepted record. Historical snack_claims retained but no active snack operation.
- competition_versions bind mechanics/settings and membership constraints. competition_members ties registration, participant and occupant. Approved competition identity binds approved attendee identity, not another congress attendee. Different roster/edit lifecycle must not erase approved history.
- evaluation_submissions link version, attendance/access and occupant; later preferred_certificate_name and certificate_delivery_email verification state; alternate address can be corrected only under existing unverified rules. registration_email_verifications expanded from registration kinds to evaluation and tracking, with scoped policy/occupant references.
- certificates tie evaluation, participant, occupant and template; files private, revocation protected. email_messages contain status/lease, encrypted payload and scoped related objects, email_delivery_attempts retain provider attempt evidence. Accepted ≠ delivered.
- migrations ledger is managed by Laravel; test harness verifies 13-migration empty baseline restored after testing 26 migrations. No actual hosted columns/table inventory queried in Phase 17. DB constraints, RLS and functions must be checked from migrations and real authorized restore validation. Do not run schema migrations merely to check these diagrams.

## Migration inventory

1. 0001_01_01_000000_create_users_table.php
2. 0001_01_01_000001_create_cache_table.php
3. 0001_01_01_000002_create_jobs_table.php
4. 2025_08_14_170933_add_two_factor_columns_to_users_table.php
5. 2026_12_01_153043_create_mritcong_core_foundation.php
6. 2026_12_01_153705_create_mritcong_security_foundation.php
7. 2026_12_01_154443_create_mritcong_configuration_foundation.php
8. 2026_12_01_155517_create_mritcong_registration_foundation.php
9. 2026_12_01_160044_create_mritcong_attendance_foundation.php
10. 2026_12_01_161643_create_mritcong_competition_foundation.php
11. 2026_12_01_162137_create_mritcong_evaluation_certificate_foundation.php
12. 2026_12_01_162726_create_mritcong_email_foundation.php
13. 2026_12_02_123500_add_personnel_session_generation.php
14. 2026_12_06_060000_use_single_congress_date.php
15. 2026_12_06_070000_allow_free_participant_registration.php
16. 2026_12_06_080000_add_preferred_certificate_name.php
17. 2026_12_06_090000_add_certificate_delivery_verification.php
18. 2026_12_06_100000_allow_unverified_certificate_email_correction.php
19. 2026_12_06_110000_create_registration_email_verifications.php
20. 2026_12_06_120000_add_shared_evaluation_email_access.php
21. 2026_12_11_030000_allow_personal_bulk_qr_credentials.php
22. 2026_12_11_040000_add_tracking_email_verification.php
23. 2026_12_11_050000_add_structured_attendee_details.php
24. 2026_12_13_030000_add_automatic_registration_availability.php
25. 2026_12_13_040000_create_attendee_identities.php
26. 2026_12_13_120000_create_snack_claims.php
