# Phase 24 — final consolidated operational acceptance (prepared in Phase 23)

Owner: ____________________  Tester(s): ____________________
Release commit: ____________________  Deployment ID: ____________________
Date/time (Asia/Manila): ____________________  Device/browser(s): ____________________

This checklist supersedes the historical Phase 18 matrix and Phase 20 supplemental scenarios for final acceptance. It retains their criteria and adds the Phase 22/23 cross-module checks. Do not begin mutation-oriented manual exercises against shared production. No fake production registration, payment, QR scan, evaluation, invitation, mail, bulk load or fault injection.

**Sequence:** first complete the Phase 23 local regression and local commit. Before enabling the accumulated release, separately approve the guarded Phase 20 schema deployment and consistent production database/private-volume backup and isolated recovery evidence. After successful target deployment/startup/health and restoration of normal public access and operational Brevo, run this one consolidated manual acceptance cycle. If the owner chooses to defer deployment, keep production on Phase 18 and do not mark the candidate officially accepted.

- I = isolated synthetic local or isolated staging environment, with separate database/private storage, offline/fake mail, no production keys.
- P = authorized read-only inspection of production, with no synthetic writes.
- L = actual live business operation only when separately authorized, using genuine eligible recipients and real operational records with permission. Do not trigger synthetic live operations.
- Each scenario starts NOT RUN. Mark PASS only after verifying actual results with evidence. Record FAIL, NOT RUN or justified N/A where applicable. Earlier automated tests do not replace physical browser/device, inbox, backup/recovery or simultaneous independent HTTP-session evidence.

| ID | Context | Scenario and acceptance criterion | Status |
|---|---|---|---|
| A01 | I/P | Correct published/current edition, editable host, ordinal, Philippine date, archived read-only, actual registration/event/evaluation/certificate settings. | NOT RUN |
| A02 | P | New active Railway deployment matches commit; /up / /login 200; incognito/group access without preview password; personnel protected; no public standalone notice. | NOT RUN |
| A03 | P/I | Roles use correct verified workspace; admin no scanner shortcut; direct forbidden paths/actions denied; no cross-role report data. | NOT RUN |
| A04 | I/P | Admin all personnel audits, committees own role/current edition, search/filter/page/count consistent; reassign/revoke/forged edition blocked; ambiguous legacy admin-only; sensitive snapshots withheld. | NOT RUN |
| A05 | I | Availability/deadline/capacity, exact Philippine date boundaries; attendance entry only, no walk-ins; the current scanner records entry attendance, pre-congress schedule independent; stale revision rejected. | NOT RUN |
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
| A16 | I | Specific recipient-facing rejection and guidance in fake outbox; no old notes/private info; disabled delivery respected, hold/re-register, controlled approved-amendment scope recorded. | NOT RUN |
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
| A33 | I/P | Correction modal keyboard/mobile, current roster and reason history accurately shown, original review and final decision mail; verify pending correction remains limited to same-fee entries; approved entries use separate controlled workflow. Production read-only only unless separately authorized. | NOT RUN |
| A34 | I | Approved free replacement: original roster and payment stay effective while proposal is pending; decline unchanged; approval issues new competition code and preserves historical code without changing congress identity/QR; three attendees scan normally through registration staff only. | NOT RUN |
| A35 | I | Paid approved addition: distinct independent Competition Committee reviewer; new separate receipt/reference, actual non-future date and exact fee; original price and verified allocations unchanged, supplemental allocated once only; same effective members and due/verified amount in list/CSV/XLSX/print. | NOT RUN |
| A36 | I | Paid decline preserves original approved roster and amount; supplemental evidence held for authorized reconciliation, no automatic refund/credit or silent release; missing, tampered, stale, paid mismatched or unauthorized requests refused. Provider unavailable/disabled decision rolls back all changes; manual retries only when safe. | NOT RUN |
| A37 | I | Two separate sessions: valid code collected before pending proposal cannot claim same attendee through other entry or pending correction; unrelated attendee/event remains allowed; decline releases reservation, approval protects active member; simultaneous competing proposals/decisions, normal submission vs amendment and bulk/individual last-place conflicts yield at most one eligible winner, no partial changes/extra messages. Not a production load test. | NOT RUN |
| A38 | I | Full roster must fit capacity; stale preview and insufficient slots rejected without partial files, counters, participants, or repeated email; last remaining individual place remains usable. | NOT RUN |
| A39 | I/P | Evaluation submission, issue and revoke reflect the same approved/current-occupant attendance and certificate status in dashboards, filtered list and exports; historical certificates and identities preserved; no stale issued status. | NOT RUN |
| A40 | I/L | Approved amendment outcome and decline notice identify proposal outcome without rejecting original entry or leaking staff reason; no duplicate notices. Inspect fake outbox in isolation; verify actual eligible recipient inbox only with separately approved live operation. | NOT RUN |

## Result log (one row per scenario)

| ID | Context | Commit/deployment | Synthetic reference or redacted input | Expected | Actual | Status | Redacted evidence | Tester/time | Issue/retest |
|---|---|---|---|---|---|---|---|---|---|
| A__ | I/P/L | | | | | NOT RUN | | | |

## Release decision

- Exact local candidate and guarded runtime gate verified: _____
- Authorized consistent DB + private-volume backup and isolated restore evidence (reference, no credentials/files): _____
- Actual candidate production startup/health, 27 applied migrations, release flag cleared, public access restored, read-only Brevo authorization: _____
- Actual authorized inbox delivery evidence (provider accepted is not delivered): _____
- Final manual results: PASS ___ / FAIL ___ / NOT RUN ___ / justified N/A ___
- Known boundaries: no automated refunds/reconciliation releases or unsupported legacy approved amendments without verified contact; no production load/fault injection. Document organizer-approved residual limitations, owners/dates and mitigation. Resolve any release-blocking failure before sign-off.
- Owner approval: _____  Date/time: _____

Use synthetic fixture examples described in phase17/TEST-AND-DEMO.md in the isolated environment only. Keep real attendee details, private receipt/QR/certificate bytes, verification codes and credentials out of evidence and handovers.
