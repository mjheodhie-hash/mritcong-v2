# Development roadmap

Phases 01–11 completed according to prior verified handover. Phase 12 completed and synchronized at `e3eb83f`. Phase 13 completed and synchronized at `0acf47b` with 264 automated tests, 8,306 assertions and 14 hosted manual checks. Phase 14 synchronized at `0a47af3` with 272 tests and 8,324 assertions (user report), active Railway deployment SUCCESS and three HTTP 200 endpoints. Hosted manual acceptance is intentionally deferred until Phase 18.

| Phase | Scope | Gate |
|---|---|---|
| 14 | Final UI/UX and workflow refinement (deployed; manual acceptance deferred) | Guarded full regression, desktop/tablet/mobile, accessibility, camera, certificate and email presentation acceptance. |
| 15 | Analytics, reports and performance (deployed; manual acceptance deferred) | Exact registration references and attendee export, consistent scoped metrics, guarded synthetic volume and full regression; parallel workloads remain an explicit acceptance requirement. |
| 16 | Source cleanup, workflows and security hardening (deployed; manual acceptance deferred) | Role-scoped audit, privacy consent and end-form UX, roster/contact reuse and cross-roster duplicate checks, reasoned corrections, competition eligibility/rejection and role-specific public forms. Evidence-backed cleanup, no safeguard loss. |
| 17 | Documentation and handover (documentation candidate) | Technical documentation, ERD/Draw.io, user and operational guides, testing and demonstration materials, review all outstanding workflow requirements. |
| 18 | Operational readiness and official release | Backups/recovery, complete configuration, final approval, verify all outstanding requirements and complete consolidated hosted manual acceptance without a manual recipient allowlist or MRITCONG_QA_RECIPIENTS update. Stop before Phase 19 until user verifies. |

Reconcile future scope with actual source and verified results. Keep public availability during normal releases. Physical devices, browser concurrency, certificate fidelity, accessibility and operational volume require separate evidence. Do not certify official release from automated tests or homepage health alone.

Phase 15 synchronized at `627b0bac7eec78c6696fd3593b37040b599efb30` (282 tests/8,667 assertions; Railway SUCCESS). Phase 16 deployed and synchronized at `36af4914f3b49ed5c00bbd2ef475d15c76b11c45` (284 tests/8,800 assertions; Railway SUCCESS). Phase 17 documentation candidate starts from this checkpoint. See [Phase 17 handover](phase17/README.md) for implementation boundaries and the final gate; G01 remains a decision before official release, not an implemented competition editor.

Phase 17 synchronized at `07dbd18aac4eeb914a90d292e5aaa81a6551fbf9` (Railway SUCCESS). Phase 18 candidate adds the controlled pending/on-hold amendment workflow and operational release gates; no schema/config changes. See [Phase 18 release gate](phase18/RELEASE-GATE.md). Official acceptance and G01 approved-entry scope decision remain pending. Phase 19 requires explicit owner approval after the consolidated manual verification.

Owner revised sequence after Phase 18: complete remaining technical work first and reserve the consolidated manual matrix for final acceptance. Phase 18 actual checkpoint `67e4fec32680eeae3062d1c14934113ac0da557d` deployed SUCCESS and 286/9,050 actual local regression; current sender read-only PASS. Phase 19 is test-only technical assurance; no application/schema/config changes or automatic push. Proceed with final consolidated manual verification only after remaining technical gaps and backup evidence are addressed. Final owner approval still required. See [Phase 19](phase19/TECHNICAL-ASSURANCE.md).

Owner selected separate approved-competition reopening and payment reconciliation; see [proposed design](phase19/APPROVED-COMPETITION-AMENDMENT-DESIGN.md). This test-only package does not implement it. Final acceptance remains deferred until the separately approved implementation or an explicit later change of scope.

Phase 19 locally committed at ec143dafd02484686d327ac27f175c82872f61b9 with 288 reported passing tests. Phase 20 approved-entry amendment candidate follows owner-confirmed rules; one additive migration and guarded local regression. After actual tests, backup/restore and coordinated migration release, complete any unresolved technical gates, then one consolidated manual acceptance and official sign-off. See [Phase 20 release](phase20/APPROVED-AMENDMENT-RELEASE.md).

Phase 20 locally committed at `7ed35f31623e59b626a6ad1e31b10dcfb5088abe`; remote remains Phase 18. Owner deferred maintenance and backup/recovery, authorized continued local development. Phase 21 adds isolated multi-process concurrent service assurance for ticket replay, duplicate attendee email and last-place capacity. No new schema or dependencies, and no push. Require actual guarded regression and concurrency/cleanup evidence; production backup/recovery remains outstanding before the earlier additive migration, and final manual acceptance remains last. See [Phase 21](phase21/CONCURRENT-REGISTRATION-ASSURANCE.md).

Phase 21 R1 concurrency assertions passed but cleanup failed and no source was staged. R2 must restore the retained dedicated local testing fixture and original 13/55 baseline, repeat all gates, then stage. Production maintenance/backup/migration remains deferred.

Phase 21 R2 completed locally at `9729e8fdb4adb50829f2ab164add5bb9476aaff2`; full regression, actual service contention and both cleanup/restoration gates passed according to owner. Phase 22 — cross-module workflow assurance (test-only): extend approved amendments, attendance replay, effective competition list/CSV, evaluation and certificate report state transitions; runtime gates pending. After remaining technical gaps, coordinate the accumulated production update (including Phase 20 migration), then perform the consolidated manual acceptance and sign-off. No automatic push or maintenance during Phase 22.

Phase 22 completed locally at `e5f1fd9647a88bec9047bbc295428cb9d0297d37` with actual 291/10,470. Owner approved Phase 23 final technical assurance and release consolidation: fix shared pending member reservation and prove conflicting request/failed decision/stale bulk capacity behavior; full guarded local regression and commit. Phase 24 final coordinated deployment and consolidated acceptance, no further planned development phases unless a blocking failure is discovered. Verify backups/recovery, prior additive migration, public access/Brevo and all 40 scenario rows before official sign-off; do not mark unperformed checks passed. See phase23 documents.

- Phase 24 revised: explicit risk-accepted amendment migration plus guarded empty retired attendance checkpoint removal after guarded local verification, guarded empty current-edition demonstration SQL provisioning, public/Brevo restoration, then consolidated manual acceptance. No further development phase is required unless a real defect is found.

Phase 25 R4 supersedes all uninstalled Phase 25 packages. Next gate: complete isolated tests and review; then separate controlled deployment and consolidated final manual verification.

## Phase 26 — database consolidation

Phase 26 table consolidation; Phase 27 final UI/functional corrections; Phase 28 one consolidated release and manual acceptance. Local installs/commits until final deployment.


## Phase 27 — final usability

Phase 27: final presentation corrections and local commit only. Phase 28: one consolidated release and final manual acceptance. No additional schema changes planned.


## Phase 29

Phase 29: consolidated public/workspace polish, guarded date editor, actual homepage preview, guest services and final regression. Manual acceptance and final submission follow successful hosted verification.
