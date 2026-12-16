# Phase 18 consolidated operational acceptance matrix
Owner: ____________________  Tester(s): ____________________
Release commit: ____________________  Deployment ID: ____________________
Date/time (Asia/Manila): ____________________  Device/browser(s): ____________________

Each row starts NOT RUN. Record PASS, FAIL, NOT RUN or N/A with reason and real evidence. Earlier local tests/deployment evidence does not certify final release. I = isolated synthetic/fake mail; P = authorized read-only production; L = controlled live operation only with separate explicit approval. Never perform mutation, failure, load or synthetic tests on the shared production service.

| ID | Context | Scenario and acceptance criterion | Status |
|---|---|---|---|
| A01 | I/P | Correct published/current edition, editable host, ordinal, Philippine date, archived read-only, actual registration/event/evaluation/certificate settings. | NOT RUN |
| A02 | P | New active Railway deployment matches commit; /up / /login 200; incognito/group access without preview password; personnel protected; no public standalone notice. | NOT RUN |
| A03 | P/I | Roles use correct verified workspace; admin no scanner shortcut; direct forbidden paths/actions denied; no cross-role report data. | NOT RUN |
| A04 | I/P | Admin all personnel audits, committees own role/current edition, search/filter/page/count consistent; reassign/revoke/forged edition blocked; ambiguous legacy admin-only; sensitive snapshots withheld. | NOT RUN |
| A05 | I | Availability/deadline/capacity, exact Philippine date boundaries; attendance entry only, no walks-in/snack, pre-congress schedule independent; stale revision rejected. | NOT RUN |
| A06 | I | Linked modal only in applicable forms, initial "I agree" required before code/upload; version and authority/distribution; final "I confirm… acknowledge" required, unchecked and forged submission denied. | NOT RUN |
| A07 | I | Conditional student/faculty/other fields and required markers, contact validation and field error recovery, final confirm reset after edits, paid/free receipt validation. | NOT RUN |
| A08 | I | Individual correct/wrong/expired/replayed code, request/attempt limits, own tracking reference, no other records, stale policy/deadline blocked. | NOT RUN |
| A09 | I | Latest 8-column XLSX/CSV, valid 2/30 rows, role-specific data, missing column/email/mobile, formula/type/size errors; prior evidence readable; common school/address. | NOT RUN |
| A10 | I | Repeat representative allowed, normalized duplicates within/across active registrations, stale preview blocked, distinct same names not alone duplicate, no record leak, capacity counts slots. | NOT RUN |
| A11 | I | Paid proof and actual transaction independently verified; free no payment; duplicate/mismatch refused; meaningful decisions, review once; documented exception, no walk-in. | NOT RUN |
| A12 | I | Authorized correction/replacement reasons/evidence, before/after actor/history, revoke old credential, no attendance/certificate transfer; routine config no extra reason; see A31–A33. | NOT RUN |
| A13 | I | Every approved active bulk member gets personal fake-outbox confirmation/QR and representative separate; retries no duplicate; old identity blocked. | NOT RUN |
| A14 | I/P | Event cards/mechanics/fees and per-event availability, confirmed attendee instruction, eligible self-entry or authorized member/coach codes. | NOT RUN |
| A15 | I | Unapproved/wrong member/event/role, duplicates, size/coach limit, missing document, separate payment, eligibility changed before review blocked. | NOT RUN |
| A16 | I | Specific recipient-facing rejection and guidance in fake outbox; no old notes/private info; disabled delivery respected, hold/re-register, G01 scope recorded. | NOT RUN |
| A17 | I | Physical phone/laptop camera permission/start/stop/switch/recovery; invalid/revoked/wrong edition denied; manual lookup authorized; repeat preserves first time; group only selected present. | NOT RUN |
| A18 | P/I | Role chart/slicer/dashboards match authorized institution/type/filter counts; current occupant, no added competition attendance. | NOT RUN |
| A19 | I/P | Exact pending references vs pending bulk; search/order/page, select matching/current/selected, deselect, empty/stale/unauthorized columns; reference-only privacy; CSV/XLSX/print matching IDs/counts and caps. | NOT RUN |
| A20 | I/P | Competition event/status/format/institution export/list/chart match; permission, formula-safe workbook, historical names/data change timing. | NOT RUN |
| A21 | I/P | 320/390/768/1024/1440/1920 CSS px, 200% zoom, no whole-page overflow; labeled table scroll, keyboard/focus/Escape, contrast, reduced motion and error status across roles. | NOT RUN |
| A22 | I | Invitation used/expired/mismatch/retry and separate privacy; actual certificate PDF for long/short names, approved artwork and download/verify on mobile. | NOT RUN |
| A23 | P/L | Config/current authorized sender read-only, scoped worker, cutoff/budget, no QA allowlist; sanitized counts; accepted not delivered. | NOT RUN |
| A24 | I/L | Fake captured confirmation/QR/rejection/password reset, HTML/text/attachment and mobile clients; explicit approved actual eligible recipient and inbox confirmation only if separately authorized; no fake production registration. | NOT RUN |
| A25 | I | Shared evaluation email and eligibility, initial/final consent, typed/matrix required/optional and bounds, duplicate/expired access, preferred name, alternate verified delivery, authorized PDF and no duplicate issue. | NOT RUN |
| A26 | I | Admin succession/recovery and role change/revocation preserves history, session/token invalidation, no second active admin; no live takeover. | NOT RUN |
| A27 | I | Two-tab and separate-session races: duplicate email/stale roster/last capacity/transaction/approval vs replacement/scan/evaluation/issue; one valid commit, controlled rejection, no extra records/emails. | NOT RUN |
| A28 | I | Gradual 300 fictional attendee workload, larger target (e.g. 5,000) only after fixture review and owner thresholds; measure latency/rates/errors/CPU/memory/locks/count integrity. No production load. | NOT RUN |
| A29 | I | Simulated storage missing/unwritable, provider/network timeout, invalid upload, worker lease: coherent records and no secret leak/unsafe retry; recovery preview and controlled restore. | NOT RUN |
| A30 | I/P | Authorized DB/volume backup inventory/hash/date, protected key custody, isolated restore with egress disabled, records/file-reference consistency, actual recovery time/point and rollback plan. No production restore drill. | NOT RUN |

| A31 | I | Competition Committee corrects pending/on-hold same-fee roster: add and replace, approved identity and same school, PDF, reason, explicit confirmation, old row preserved, private files/history, hold and fresh review. No attendee count or fee changes. | NOT RUN |
| A32 | I | Unauthorized, wrong edition/institution, duplicate, limits, stale revision/replay, missing/tampered PDF, original document validity, paid fee-changing, already approved/allocated/closed entry, two-session approval vs correction; no partial change or duplicate delivery. | NOT RUN |
| A33 | I/P | Correction modal keyboard/mobile, current roster and reason history accurately shown, original review and final decision mail; verify approved-entry limitation with organizer explicitly. Production read-only only unless separately authorized. | NOT RUN |

## Result log (copy per scenario)
ID | context | commit/deployment | synthetic ID/input (no personal data) | expected | actual | PASS/FAIL/NOT RUN/N/A | redacted evidence | tester/time | issue | retest
---|---|---|---|---|---|---|---|---|---|---
A__ | I/P/L | | | | | NOT RUN | | | |

## Release decision
1. Runtime gates for any source changes and docs integrity gates passed; exact deployed commit verified.
2. Review every row with owner. Resolve blockers; any justified N/A or deferred non-blocking item documented with owner, risk and due date. Do not mark unverified work passed.
3. Verify the limited G01 implementation and explicitly accept the approved-entry/payment-changing restriction or commission a separate reconciliation workflow. Confirm public access and operational Brevo without MRITCONG_QA_RECIPIENTS, unchanged historical records and intended production config.
4. Owner approval: ____; date/time: ____; exceptions/action owners: ____; actual backup/restore evidence: ____.
5. Owner subsequently requested remaining technical development first and the consolidated manual matrix last. The test-only Phase 19 assurance candidate may precede manual acceptance; no official release or unverified PASS. See [Phase 19](../phase19/TECHNICAL-ASSURANCE.md).
