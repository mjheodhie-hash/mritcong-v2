# Known issues and verification gaps

- Phase 12 resolved observed startup, configuration and Brevo authorization failures. Historical root cause was not proven. Keep diagnostic guards.
- Password reset inbox receipt was verified before Phase 14. Phase 14 adds a styled reset action and message frame; actual Gmail/Outlook/mobile rendering and new-template delivery remain unverified. Provider-rewritten sender address and NULL delivered_at are provider/domain and delivery-status reporting review items, not corrected by styling.
- Phase 13 passed 264 tests and 14 hosted smoke checks. Full browser/device/accessibility, actual cross-role journey, storage/network failures and parallel multi-session HTTP tests remain outstanding. Use isolated synthetic data.
- Phase 14 adds camera recovery and stops streams on hidden/pagehide; permission prompts, device list availability, camera switching, and physical scanning depend on browser/device support. Actual scanner must be tested. A pending scan already submitted may still complete after camera stop; verify server records before retrying. Test camera mode does not record attendance.
- Certificate name preview is approximate and cannot guarantee PDF typography or placement. Check generated PDF, QR and name size on synthetic records. No change to server renderer or upload constraints.
- Session locks cover listed routes sharing a session with a finite lease. Separate-session approval/capacity races still rely on database guards. Phase 15 must test operational volume and saturation.
- Report selection limit 50 IDs, XLSX cap 10,000 and printable cap 2,000 require analytics/performance review. No increase without tests. No new export behavior in Phase 14.
- Entry attendance only. Phase 24 R2 removes the unused snack table/checkpoint column if universally empty; any retained snack/non-entry history must be reviewed before release.
- Legacy QA/Resend cleanup requires Phase 16 audit. No production recipient allowlist required. Preserve existing operational mail safeguards.
- Source reconstruction from sanitized Phase 11 archive + Phase 12/13 patches omits some actual committed binary fixtures and .npmrc. User's complete exact Git commit remains authoritative. Full PHP 8.5/Pest/Blade/PostgreSQL, TypeScript type check, frontend build and real browser rendering are pending in the user's environment; offline tests and syntax checks are not equivalents.

## Phase 15 follow-up

- Phase 14 deployed successfully; user deliberately deferred hosted manual acceptance until Phase 18. Actual device, PDF, inbox, accessibility and full multi-role workflows remain pending.
- Phase 15 provides grouped counts, exact registration-reference list, projection and dashboard-to-report filters plus competition export aggregation. No independent real PostgreSQL benchmark or parallel HTTP load test could be run in the package builder. Full guarded local regression, production-safe workload planning and separate multi-session load acceptance remain required.
- Existing CSV cursor may buffer driver data; it is not a guarantee of constant process memory or snapshot parity across separate HTTP requests. Reports reflect committed data at each request. XLSX/print caps remain 10,000/2,000 and selected rows 50. Oversized dashboard filter URLs require narrowing selection.
- College/institution chart groups by institution ID; institutional report may preserve distinct historic name snapshots. The linked attendee report is person-level, with matching filters and count.
- Phase 15 was synchronized; Phase 16 candidate implements the listed workflow changes.

## Phase 16 follow-up

- Actual browser and assistive-technology behavior, PDF, phone camera and real email delivery remain unverified. The initial consent step cannot safely be removed because email and roster uploads already process personal data; final linked confirmation is also required. Existing separate privacy/terms versions remain supported.
- Historical role-null and ambiguous legacy audit events are admin-only; do not assign retrospective roles based on current membership. Committee views are confined to their current edition and operational modules. No raw reasons or sensitive snapshots in general audit list.
- Existing attendee replacements and authorized additions have reason/evidence. No new post-submission competition roster editing workflow is introduced; reject/re-register where appropriate unless a separately designed audited change is approved. Before official release, verify which roster changes organizers need.
- Rejection messages need the edition approval-email setting enabled and delivery ready; existing older rejection messages are not re-sent with notes. Operational actual inbox delivery remains an acceptance item.
- Builder lacks PHP, Composer, PostgreSQL, installed frontend deps and PowerShell. Direct JS checks could not run due to absent TypeScript. All are required by the guarded Windows installer; static integrity does not prove functional success.

## Phase 17 reconciliation

Earlier builder limitations and failed R2/R3 attempts are historical. User reported final Phase 16 R4 full runtime gate passing (284 Pest tests/8,800 assertions); active deployment SUCCESS, three HTTP 200. Phase 17 has no runtime changes. Remaining acceptance gaps are consolidated in [traceability](phase17/TRACEABILITY.md) and [Phase 18 matrix](phase17/PHASE18-ACCEPTANCE.md). All Phase 18 rows deliberately start NOT RUN; earlier smoke/regression evidence is not manual sign-off. G01 competition post-submission in-place roster change remains open: owner decision and controlled implementation/test if required, or documented reject/re-register acceptance. No schema workaround, no QA recipient allowlist, no production synthetic writes.

## Phase 18 candidate follow-up
Pending/on-hold same-fee competition amendments now have a controlled form and server endpoint, but runtime tests and acceptance not yet run. G01 remains partly open for approved entries and changed fees: do not reopen or manually edit approved records; owner must accept the limitation or request separately designed reconciliation. No automated evidence of true concurrent HTTP, actual failure or workload tests, inbox, camera, PDF fidelity, backup/restore or final release yet. See phase18/RELEASE-GATE.md.

## Phase 19 follow-up

Phase 18 automated gate and deployed candidate passed, including read-only sender authorization. New tests are scoped to isolated sequential service workload and simulated private file write failure, pending full execution. Parallel HTTP across sessions, actual provider/storage outage, operational backup/recovery evidence, G01 approved-entry decision, camera/browser/PDF/inbox and consolidated final acceptance remain outstanding. Do not assume 300 local sequential registrations establish simultaneous-user capacity. No reinstallation of older releases or QA recipient changes.

G01 direction is now selected: separate approved-entry reopening and payment reconciliation design (phase19/APPROVED-COMPETITION-AMENDMENT-DESIGN.md). Current approved-entry edit guard stays active pending organizer policy and implementation.

## Phase 20 follow-up
G01 controlled approved-entry add/replace candidate implemented; runtime and final manual acceptance pending. Declined supplemental claims/fee reductions and overpayments require authorized external reconciliation; no automated settlement release or refund/credit ledger without organizer policy. Legacy/internal entries without original verified contact cannot amend via this workflow. Parallel HTTP workload, actual private volume/provider failure, backup/restore, browser/mobile, camera, PDF fidelity and final inbox confidence remain outstanding. Never push the additive migration as an ordinary deploy.

## Phase 21 follow-up
A guarded local multi-process service probe addresses simultaneous individual submission contention (same ticket, normalized duplicate email, final capacity slot); actual run pending. It is not multi-session HTTP, bulk or competition-amendment decision contention, or a load/SLA benchmark. User deferred maintenance/backup/recovery; no production changes or acceptance sign-off. Preserve the Phase 20 guarded migration, historical records and public/Brevo behavior. The earlier outstanding device, provider, storage, certificate and final inbox checks remain.

Phase 21 R1 observed three successful concurrency cases and 291 passing tests, but isolated fixture cleanup failed on a QueryException; original schema restoration stopped safely. R2 fixes the missing handling of named immutable history/slot triggers solely inside the verified synthetic cleanup transaction, and adds exact-fixture recovery. It emits a sanitized SQLSTATE on DB errors. R2 execution is pending.

## Phase 21 R2 resolution and Phase 22 follow-up

Owner reports successful guarded recovery, concurrent probe cleanup, complete trigger-state parity and original 13/55 schema restored; local Phase 21 no longer has an unresolved retained synthetic fixture. Phase 22 extends cross-module test assertions but new runtime results are pending. Separate-session HTTP, bulk/competition amendment races, device/camera, actual PDF/inbox/provider/storage behavior and production recovery remain unverified. Phase 20's additive migration still has not been applied to production. Do not treat clean local commits as operational acceptance.

## Phase 23 follow-up

Phase 22 actual runtime gates passed locally. Source review identified that ordinary entry submission and pending roster correction did not enforce the same pending approved-proposal attendee reservation as the amendment paths. Phase 23 shares the predicate under the existing edition lock, with targeted conflict and retry regression. Expected actual runtime checks pending. The bulk stale preview and amendment rollback assertions are separate transactional requests, not new simultaneous HTTP/worker evidence for those paths. True simultaneous bulk/competition HTTP, device/accessibility, verified actual PDF/inbox/provider/storage behavior, backup/restore and final owner sign-off remain explicit Phase 24 acceptance gates. No automated settlement release for declined paid amendments, fee reductions, refunds or legacy unverified contacts. Prior Phase 20 production migration remains outstanding.

- Owner chose to waive verified production backup/restore for this project. Recovery cannot be assured if the migration fails; no evidence of data recovery exists. Normal operational use should not adopt this exception. Current-edition demonstration provisioning and actual SQL verification/manual acceptance remain pending; no synthetic certificates or real contact details are included.

Phase 25: attendee IDs are not secret. Verified contacts can attempt unauthorized pending roster reservations; committee must verify authority and hold/reject unauthorized entries. Full runtime regression and hosted manual confirmation remain pending.

- Phase 25 R2: see [workflow and design refinement](phase25/WORKFLOW-AND-DESIGN-REFINEMENT.md) for the consolidated UI, attendee ID, consent, demonstration phone repair and acceptance requirements.

- Phase 25 R4: consolidated UI, roster import and attendee ID corrections plus implemented independent bulk member verification candidate. See [workflow](phase25/WORKFLOW-AND-DESIGN-REFINEMENT.md), [verification](phase25/BULK-MEMBER-VERIFICATION.md) and [ERD](phase25/BULK-MEMBER-VERIFICATION-ERD.md). Exact Phase 24 base; 29 candidate migrations; full isolated runtime and final hosted acceptance pending.

## Phase 26 — database consolidation

55 tables is intentionally not an arbitrary minimum. Live production may contain unexpected historical retired-table rows; consolidation must refuse, not discard. Full catalog ERD and live workflow validation remain pending.


## Phase 27 — final usability

Full live mobile/tablet/desktop workflow acceptance remains pending until the consolidated deployment. The browser fixture and React server-render check do not establish complete real-device interactions.


## Phase 29

The Phase 29 date-edit follow-up allows administrator rescheduling with existing attendance, evaluation and certificates while retaining every existing record. Prior email delivery and printed material are not updated automatically by editing congress details. Live browser and full runtime evidence still required for Phase 29.

- Homepage HTTP 500 after Phase 29: deployed Vite manifest lacked the welcome page entry while the health check, login, tracking, evaluation and certificate verification returned HTTP 200. Hotfix extracts the shared homepage and adds a Docker build gate; confirm the automatic redeployment and verify public access and appearance preview before closing.

- Registration email redirect hotfix: a guest page without referrer information could send a failed email request back to the current branding image rather than the form. For individual, bulk and competition email request/verify POST validation failures, the handler now selects the matching email form explicitly; normal error messages and JSON 422 responses are retained. The existing recipient, cooldown, request and code-attempt limits are unchanged. Regression covers the asset as the previous URL, all three registration types, and the request/verify error paths. The exact reason a particular hosted email request was rejected must be read from the form after deployment; real inbox and full workflow confirmation remain manual acceptance items.
