# Phase 18 — operational readiness and official release candidate

## Baseline and scope
Phase 17 synchronized at `07dbd18aac4eeb914a90d292e5aaa81a6551fbf9` on feature/post-defense-redevelopment. User-reported active Railway deployment 7422148c-6628-42c5-a629-c416dfd2ede7 SUCCESS; /up, / and /login HTTP 200. Phase 16 remains the last reported full runtime regression (284 cases, 8,800 assertions). Phase 18 is a code-and-documentation candidate, not an official release certification.

### Competition roster amendments
- Current-edition Competition Committee only. Open an entry awaiting review, search for the confirmed attendee under Contestant eligibility, copy their actual attendee code, choose Correct roster and Add or Replace. For a replacement choose an existing member; their contestant/coach role stays the same. For addition choose the role. Enter a meaningful reason, upload a signed authorization PDF (including representative authorization, current participant privacy notice acknowledgment and applicable supporting documentation), and explicitly confirm.
- Server validates signed-in role/current edition, active approved occupant/identity, matching institution, original published mechanics, valid count and coach constraints, no active duplicate in the event, unchanged amount due, pending/on-hold payment claim, no active allocation, supported event and current published privacy notices. The current edition and competition entry are locked. Old member is marked removed, not deleted; new member linked to existing attendee identity. Neither congress participant count nor congress fee changes. Original pricing snapshot remains the submitted pricing record; the corrected active roster is the current count. Entry goes on hold. No message is queued solely for the correction.
- Private PDF is append-only under its unique amendment field, with hash verification. Audit links member IDs, before/after status, actor, reason, time, evidence ID and current policy hashes. Committee details provide amendment reasons/history; public pages and general audit listing do not expose private evidence. A failed DB transaction removes files staged by that operation. Original documents and policy acknowledgments remain intact.
- Reviewer must refresh, inspect the whole roster, review original required submissions AND every amendment PDF for actual authorization and document validity. Stale review requests fail closed, including an old review form lacking the new revision for a corrected entry. The fee/payment verification rules remain. Do not approve if roster-specific original supporting documents are no longer valid; obtain proper evidence or use the normal reject/new-registration process. Final decision uses the existing configured operational email path and verified contact, not a new recipient list.
- Deliberate boundary: no in-place edits to approved, rejected, cancelled, historical or started/expired competition entries; no correction that changes amount due or already reviewed/allocated payments. Approved entries have durable competition identity, decision and email/payment history. There is **no approved-entry reopen workflow** in this release. Obtain organizer-approved separate handling, rather than modifying production rows or making conflicting duplicate applications. G01 remains partly open until owner explicitly accepts that restriction or commissions a safe reversal/reconciliation workflow. No migration or dependency changes.

## Release sequence
1. Verify exact base and clean branch; download and SHA-256-check the guarded package; use the guarded local installer, not the old Phase 16/17 package. Full locked dependencies, offline scripts, PHP/Blade lint, Pest Unit + Integration, safe local schema upgrade/restoration, frontend build/types and presentation scripts must pass; expected 150 unit + 136 integration cases (286 total), subject to actual results. Phase 18 test adds two integration provider scenarios for additions/replacements, role restrictions, stale revision/replay, size/duplicate, evidence, history and reviewed entry refusal, plus paid per-contestant fee-changing addition refusal and same-fee replacement. Physical concurrency, actual storage failure and original required-document scenarios still require isolated acceptance. Never run these against Supabase/Railway.
2. Before release review source changes, actual logs, and verify same remote HEAD. Execute authorized database and private-volume backup and isolated restore rehearsal following [Operations](../phase17/OPERATIONS.md). Record backup/restore evidence below, not secret contents. If no approved consistent backup or restore path, stop official release. No forced public shutdown; coordinate any needed quiet/snapshot window with owner.
3. On passing local checks plus authorized backup readiness, commit/push once; verify connected deployment SUCCESS and correct ID, startup validation/preflight, three public HTTP 200 endpoints, role permissions and configuration. Keep public site accessible and operational mail configuration. No Railway variable or migration release flag changes are needed.
4. Execute [consolidated acceptance matrix](../phase17/PHASE18-ACCEPTANCE.md), including new roster scenarios A31–A33, in its specified I/P/L environments. No fake production registrations, payments, scan records, evaluation, invitations, email sends or load tests. User may use the live site for read-only inspection; separately authorize actual operational end-to-end email with genuine eligible recipients. Check sender read-only first. HTTP 200 and provider accepted do not prove final acceptance or inbox delivery.
5. Record actual results, unresolved issues and retest. Official release requires final owner decision; stop before Phase 19 until explicit approval.

## Release evidence record
Fill this in only after execution. No actual attendee identities, credentials, URLs containing tokens, receipts or private files.

| Gate | Status | Evidence or record reference |
|---|---|---|
| Candidate package and patch validation | NOT RUN (user) | ZIP SHA-256, exact Git checkpoint, staged files |
| Full guarded local runtime suite | NOT RUN | actual unit/integration/assertion totals, lint, schema restore, build |
| Consistent authorized DB backup | NOT RUN | source, time, restricted inventory/hash, custodian |
| Consistent private volume backup | NOT RUN | source, time, restricted manifest/hash, custodian |
| Isolated restore/recovery rehearsal | NOT RUN | parity and file checks; recovery time and point |
| Production deployment and read-only health | NOT RUN | exact commit/deployment ID, 3 HTTP statuses, sanitized logs |
| Sender check and operational delivery | NOT RUN | sender status, scoped worker, accepted vs actual inbox |
| Consolidated acceptance A01–A33 | NOT RUN | actual pass/fail/not run/justified N/A by tester, context and evidence |
| G01 approved-entry limitation accepted | NOT RUN | owner decision and follow-up if needed |
| Official release | NOT RUN | owner approval, date/time Asia/Manila and exceptions |
| Phase 19 authorization | NOT RUN | separate explicit user approval |

No production data, variables, keys, migration ledger, provider account or live deployment was modified by the candidate builder.
