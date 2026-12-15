# Consolidated requirements baseline

This is a working record of prior decisions and observed Phase 12 scope, not a claim that all user-facing paths are fully verified. Changes in future phases require explicit decisions and regression coverage.

- One ordinary congress edition creation workflow; editable host, stable generated slug, one current published edition, historical settings preserved. One Philippine congress date; entry attendance restricted to that date; retired snack operations remain disabled and historical records preserved. Separate pre-congress activities do not extend it.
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
