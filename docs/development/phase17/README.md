# MRITCONG-v2 | Phase 17 handover
**MIMAROPA Regional IT Congress management system**
Documentation baseline: Phase 16 commit `36af4914f3b49ed5c00bbd2ef475d15c76b11c45` on `feature/post-defense-redevelopment`.
Evidence date: 16 December 2026, Philippine time. This is a documentation-only candidate for Phase 17, not official operational certification.

## Reading order
| Document | Intended reader |
|---|---|
| [Technical system guide](TECHNICAL-GUIDE.md) | Developers, defense reviewers |
| [Data model and database reference](DATABASE-REFERENCE.md) | Developers, database maintainers |
| [Editable architecture, workflows and ERD](MRITCONG-v2-Diagrams.drawio) | Developers, reviewers; open in diagrams.net |
| [User and personnel guide](USER-GUIDE.md) | Administrator, both committees, guests |
| [Operational runbook](OPERATIONS.md) | Authorized technical administrator |
| [Test evidence and demonstration guide](TEST-AND-DEMO.md) | Developers, defense presenters |
| [Requirements traceability and release gaps](TRACEABILITY.md) | Owner and reviewers |
| [Phase 18 acceptance matrix](PHASE18-ACCEPTANCE.md) | Owner and authorized testers |

The permanent development documents in the parent directory remain part of this handover: [current state](../CURRENT-STATE.md), [requirements](../REQUIREMENTS.md), [decisions](../DECISIONS.md), [roadmap](../ROADMAP.md), [known issues](../KNOWN-ISSUES.md), [test history](../TESTING.md), [deployment](../DEPLOYMENT.md) and [handover](../HANDOVER.md).

## Status boundaries
- Phase 16 local guarded regression, staging, GitHub synchronization and Railway health: passed as reported by the user. 284 Pest tests, 8,800 assertions, 37 compiled Blade views, build and types passed.
- Phase 17 changes documentation only; there is no new application, migration, dependency, runtime setting or database change. The Phase 16 test record is carried forward, not described as a newly executed suite.
- Phase 18 must verify actual hosted manual behavior, physical camera, PDF output, accessibility, controlled delivery, concurrency/load and recoverability. Test synthetic writes and load away from production. Do not mark untested steps passed.
- Phase 19 remains blocked until the owner reviews completed Phase 18 evidence and explicitly approves continuation.
- Existing public access and operational Brevo configuration remain unchanged. No `MRITCONG_QA_RECIPIENTS` update, QA edition, production dump or secrets are required to install these documents.
