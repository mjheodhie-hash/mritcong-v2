# Conversation and developer handover

Start with CURRENT-STATE, REQUIREMENTS, DECISIONS, KNOWN-ISSUES, ROADMAP, TESTING, DEPLOYMENT, FUNCTIONAL-VERIFICATION and UI-WORKFLOW-ACCEPTANCE in this directory. Record actual commit, test counts, deployment ID/status and redacted diagnostic outcomes after each phase. Do not include secrets, actual attendees, payment evidence, private QR or certificate files. For future sanitized source handovers, retain safe .npmrc, committed blank templates and synthetic fixtures. Never share .env, vendor, node_modules, runtime storage, dumps or credentials.

Phase 13 is confirmed complete and synchronized at `0acf47bdc493e33feae77db37cde4c8b141d71f7` (264 tests, 8,306 assertions; deployment `8c0cb4c0-5bd2-4a3e-8a2e-5b46f39a6ca1`). Phase 14 is a guarded patch against that exact checkpoint, with complete committed local source authoritative. The shared source archive omitted legitimate files; never substitute synthetic binary files or remove checks to make an installer pass. Preserve public access for group review and the consolidated release procedure. No production recipient allowlist update in Phase 18 or routine operations. Keep all remaining acceptance gaps visible until tested.

Phase 14 verified deployed: `0a47af37a78692244772174b31ad5da76460458f`, 272 tests/8,324 assertions (user report), Railway deployment `4f1af72c-5689-40b4-9d8a-09d95fd346c6` SUCCESS and /up, /, /login HTTP 200. Phase 15 is a guarded candidate over this checkpoint. See PHASE15-REPORT-ACCEPTANCE.md and all newly recorded requirements; user will complete consolidated hosted manual acceptance after Phase 18, before proceeding to Phase 19. Do not re-run old release commands against an advanced HEAD or set MRITCONG_QA_RECIPIENTS. No changes to schema, dependencies or production variables in Phase 15.

Phase 15 synchronized at `627b0bac7eec78c6696fd3593b37040b599efb30`, 282 cases/8,667 assertions and Railway `cb7aa3aa-5817-4985-902d-f3677167fcef` SUCCESS. Phase 16 is a guarded source-only candidate against that exact hash; verify actual local results then commit/push once. Read PHASE16-WORKFLOW-ACCEPTANCE.md, including privacy processing constraints, audit history redaction, strict future roster uploads and competition rejection delivery. Do not claim Phase 16 complete before actual gate results.

Phase 16 user verified at `36af4914f3b49ed5c00bbd2ef475d15c76b11c45` (284 Pest cases/8,800 assertions; 37 compiled views, restored isolated 13-migration baseline, frontend passed; deployment `675c4cfd-02f1-4c4a-86fb-d0fd6466b2c6` SUCCESS, three HTTP 200 endpoints). Phase 17 is documentation-only against that baseline. Start with [Phase 17 handover](phase17/README.md); read traceability G01 and Phase 18 matrix. Do not repeat Phase 16 installer against advanced HEAD. Record Phase 17 actual commit/status after user synchronization; do not invent it. No runtime changes or new test-run claim. Do not begin Phase 19 before user verifies and explicitly approves.

Phase 17 synchronized `07dbd18aac4eeb914a90d292e5aaa81a6551fbf9`, user-reported Railway deployment `7422148c-6628-42c5-a629-c416dfd2ede7` SUCCESS, three HTTP 200. Phase 18 is a guarded candidate over that exact base. Start at [release gate](phase18/RELEASE-GATE.md); do not reinstall older packages. Record actual runtime and hosted evidence, authorized backups and restore rehearsal, A01–A33 acceptance and G01 owner decision. Same-fee pending/on-hold roster amendments only; approved-entry reopening not implemented. Do not add MRITCONG_QA_RECIPIENTS or alter production configuration. Stop before Phase 19.

Phase 18 verified at `67e4fec32680eeae3062d1c14934113ac0da557d`, 286/9,050, Railway `503b1d0b-b286-4ce5-ada7-9f1ecf965738` SUCCESS; public HTTP 200 x3 and read-only Brevo sender PASS. The owner now wants manual acceptance last, after remaining technical work. Phase 19 test-only patch can be staged after full guarded local runtime checks; no application changes or need for immediate production deployment. Review [Phase 19 technical assurance](phase19/TECHNICAL-ASSURANCE.md) and record actual tests/backup/recovery, G01 owner choice and final A01–A33. No secrets, private files or real records in this package.

Owner selected controlled approved competition amendments; read phase19/APPROVED-COMPETITION-AMENDMENT-DESIGN.md for proposed state, ledger, identity and email revision rules. It is not yet implemented.

Phase 20 candidate targets local Phase 19 ec143dafd02484686d327ac27f175c82872f61b9. [Controlled amendment implementation and release gates](phase20/APPROVED-AMENDMENT-RELEASE.md). Local guard only, backup/restore and coordinated schema deployment before push. Keep manual acceptance last. Current production is Phase 18; no QA recipient changes.

Phase 20 actual local checkpoint `7ed35f31623e59b626a6ad1e31b10dcfb5088abe`; user deferred maintenance and actual backup/recovery to continue locally. Do not imply recovery was verified. Phase 21 is a test/documentation candidate only, with three actual concurrent service batches under local test guards after full regression. Start at [Phase 21 assurance](phase21/CONCURRENT-REGISTRATION-ASSURANCE.md); no automatic deployment/push because the accumulated Phase 20 migration still needs a separately coordinated release. No new QA recipient configuration. Final hosted manual verification remains last.

Phase 21 R1 retained the dedicated 27/60 isolated candidate after successful Pest/concurrency checks but failed cleanup. R2 offers explicit known-fixture recovery followed by the original 13/55 restore and full rerun. Do not reset, truncate, run other tests, or use production / ordinary development database credentials. Preserve original failed worktree for diagnosis. No application changes.

Phase 21 R2 local verified checkpoint `9729e8fdb4adb50829f2ab164add5bb9476aaff2`, 291/10,168 owner-reported, three contention batches/eight workers, both retained-fixture and fresh-probe cleanup successful, original schema restored. For Phase 22 use exact committed base and new guarded ZIP, no retained-fixture recovery flag, existing local tester only. Read [Phase 22 cross-module matrix](phase22/CROSS-MODULE-ASSURANCE.md). Do not run old Phase 20 backup prompts now or change Railway variables; keep candidate local until agreed coordinated production migration. Record actual new assertions and commit before planning further. One final manual acceptance, not repeated phase-by-phase.

Phase 22 actual local checkpoint `e5f1fd9647a88bec9047bbc295428cb9d0297d37`; 291 tests/10,470 assertions and all guarded restoration and build gates. Phase 23 exact-base guarded package changes the two competition controller paths to share the pending-proposal predicate; new regression plus existing guards; expected 292 tests, actual results pending. Follow [Phase 23](phase23/FINAL-TECHNICAL-ASSURANCE.md). Phase 24 uses a single 40-row [final checklist](phase23/FINAL-ACCEPTANCE.md); no manual verification in Phase 23. Last verified remote Phase 18 remains active, additive Phase 20 schema must be coordinated separately, no changing mail/QA variables or pushing now.

- Revised Phase 24 R2 attendance-only migration, risk decision and demo SQL instructions: [REVISED-RELEASE](phase24/REVISED-RELEASE.md). Phase 23 technical evidence is owner-reported; Phase 24 remains a candidate until isolated verification and coordinated deployment. Actual manual sign-off still required.

Phase 25: use the existing confirmation email’s attendee code/ID directly. The old temporary member code route is retired. See [Phase 25](phase25/ATTENDEE-ID-COMPETITION.md). Re-run guarded full regression before release.

- Phase 25 R2: see [workflow and design refinement](phase25/WORKFLOW-AND-DESIGN-REFINEMENT.md) for the consolidated UI, attendee ID, consent, demonstration phone repair and acceptance requirements.

- Phase 25 R4: consolidated UI, roster import and attendee ID corrections plus implemented independent bulk member verification candidate. See [workflow](phase25/WORKFLOW-AND-DESIGN-REFINEMENT.md), [verification](phase25/BULK-MEMBER-VERIFICATION.md) and [ERD](phase25/BULK-MEMBER-VERIFICATION-ERD.md). Exact Phase 24 base; 29 candidate migrations; full isolated runtime and final hosted acceptance pending.

## Phase 26 — database consolidation

See phase26/DATABASE-CONSOLIDATION.md, TABLE-INVENTORY.md and LOGICAL-ERD.md. Guarded installer runs only isolated database tests, leaves staging for local commit. Production migration and hosted validation deferred.


## Phase 27 — final usability

See [Phase 27 final usability](phase27/FINAL-USABILITY.md). Continue from the committed owner checkpoint above; do not reinstall older packages.


## Phase 29

See phase29/FINAL-PUBLIC-AND-WORKSPACE-POLISH.md for proposed 9th edition settings, safe rescheduling restrictions and final acceptance. Store synthetic data provenance internally and do not report it as real.
