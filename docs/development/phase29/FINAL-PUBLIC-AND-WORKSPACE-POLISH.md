# Phase 29 — Final public and personnel workspace polish

Base: synchronized Phase 28 release, `2ff5f36dcd94642d265dedc8c7f1c67ab8acc70e`. Candidate only until guarded local checks, deployment and manual acceptance pass.

## Design and workflows

- Consistent action feedback, row highlighting (including sticky columns and keyboard focus), restrained responsive typography, and reduced-motion preferences. Shared details dialogs have semantic icons; attendee and congress details also use icon-labelled fields.
- Public homepage uses separated individual and bulk cards, competition event cards, a reorganized About section and discoverable Track registration, Evaluation and Verify certificate services. The underlying evaluation eligibility, verification and certificate checks remain unchanged. Guest Blade service pages share a compact header and visual styles.
- The institution chooser is a single searchable dropdown without a duplicate prompt. Tracking has a three-step progress indicator, accessible explicit acknowledgment and consistent results. Public privacy text remains on its purpose-specific acknowledgment flows rather than becoming a homepage page.
- Appearance editor renders the actual shared React homepage, using a public projection, the current unsaved palette, logo, banner and organizer values. The isolated scrollable viewport switches between desktop and mobile. The preview does not submit forms or navigate to external actions; draft/global scope colors are the editor's values, not a claim that they are currently published. Contrast failures still block publication; the redundant success message is removed.
- Unneeded version/history wording is suppressed in the touched operational views. Audit, immutable snapshots, consent evidence and archived records remain intact; do not erase provenance or present synthetic records as genuine.

## Current edition details

Administrator > Congress editions > Edit congress details. Editing published current edition requires a fresh revision and explicit confirmation. Theme, venue, venue address, description and congress date are editable; edition identity, institution, capacity and payment records are not changed by this endpoint. The legacy seed's trailing "(Demonstration)" display suffix is removed when saved; underlying historical/audit evidence is retained. Changing the date derives the year from that date and requires today or a future Philippine date, compatible registration/substitution deadlines and no active QR credential that would expire before the new day ends. Review all other deadlines, venue booking and attendee communications separately; old messages are not rewritten or automatically resent.

Owner-approved proposed settings for the 9th edition (not a confirmed booking):

- Theme: CODE FORWARD 2027: Building Inclusive and Intelligent Digital Futures
- Venue: Calapan City Convention Center (proposed)
- Venue address: Calapan City, Oriental Mindoro
- Description: A regional gathering of students, educators, developers and technology professionals focused on inclusive, intelligent and responsible digital innovation.

Save these from the administrator's editor after deployment. As of the Phase 29 date-edit follow-up, existing attendance, evaluations and certificates do not block an authorized date change. The old recorded timestamps and issued PDF files are retained. The scanner uses the newly configured date; records are not deleted or backdated. For real event operation, use genuine registrations only; synthetic demonstration statistics are not actual congress results. No fabricated bookings, attendance or payments are established by this update.

## Validation and rollout

No migration or dependency change (30 migrations, 55 public tables; all prior guarded fixtures retained). Keep public access and operational Brevo configuration unchanged; no QA recipient allowlist. The installer tests a separate local PostgreSQL environment and restores its baseline, verifies source integrity, builds assets, runs unit/integration/concurrency, compiled Blade and Chromium fixture checks, then stages exact files. Source-only checks are not full runtime verification.

Manual acceptance after deployment: test homepage sections and navigation, personal/bulk/competition flow and institution dropdown, tracking/evaluation/certificate eligibility, appearance preview at desktop/mobile widths with unsaved changes, button hover/focus/reduced motion, row highlight, details dialogs, reports/permissions and date editor with existing attendance, evaluations, issued certificates and an eligible fresh edition. Confirm public health, Brevo read-only sender check, and no migration/queue drift. Do not create real-provider test traffic without using controlled recipient addresses. Record any failures; deploy corrections before release sign-off.
