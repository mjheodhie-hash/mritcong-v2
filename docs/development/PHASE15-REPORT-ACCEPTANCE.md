# Phase 15 analytics, reports and performance acceptance

## Definitions

One registration reference = one submission. A bulk roster containing four members contributes one registration record, four participant slots, and only active occupants of an approved registration count as approved attendees. A competition entry or membership is not another congress attendee. Attendance, evaluation and certificate facts match current occupant, registration, edition and active associated records. Revoked/voided chains are excluded.

## Local guarded regression (synthetic only)

- Pending bulk reference exactly once vs multiple participant rows; approved/pending/rejected filters, individual vs bulk, institution, status and order. 125 synthetic references span three pages and complete CSV. No contact data exposed by reference-only report. Unknown/duplicate/nested columns 422; stale/foreign keys 409; wrong role 403. Current-page selection only visible keys.
- Open a matching report from a filtered approved attendee dashboard, including all applied dashboard slicers; verify matching row count. Verify CSV, Excel, print count and IDs, and row/column selection independently. Data may legitimately change between requests; do not compare differing versions as if they were one atomic snapshot.
- Competition committee: CSV, XLSX and print for list filters and dashboard chart filters; same saved competition versions and statuses. Committee export authorization unchanged; admin retains read-only aggregate competition view. Export aggregates members and verified payment allocations in one SQL statement; test statement count during CSV streaming. No SQL/PHP performance benchmark claim from query shape alone.
- Generated workbook text remains inline strings; formula-like CSV values escaped. Private no-store responses. Print and Excel limits remain 2,000 and 10,000 records. Matching references can be narrowed before printing.
- Verify confirmation outbox has one current personal recipient/QR for every approved active bulk member (separate from representative email); no live send. Renderer and provider remain unchanged.

## Consolidated hosted manual verification after Phase 18

- Admin, registration and competition dashboard counts and the relevant report pages; choose event/edition/type/status/institution and compare with authorized records. No scanner quick action for admin. Confirm no other committee data leak.
- Pending registrations: all references; pending bulk only; selected/current page/all matching; choose just Reference, then Excel, CSV and print; also attempt empty selection. Compare counts without creating synthetic production records.
- Approvals and participant records; attendance/evaluation/certificate status after real authorized changes; do not perform unauthorized state changes merely for acceptance.
- Competition filters and exports: event/status/format/institution; compare list and matching reports. Test allowed colleague roles, unauthorized access, historical editions and public website.
- Role/notice/roster/form/competition workflow requirements in REQUIREMENTS.md and full previous manual acceptance checklists remain in force.
- Parallel load on isolated non-production system: separately exercise dashboard/report reads, overlapping same-row approvals and capacity/duplicate submissions; record scenario, elapsed time, errors, DB/CPU/memory, lock waits and rate limiter outcomes, verify no extra rows or emails. Do not perform load testing against Railway/Supabase production. The builder has not executed this benchmark; final acceptance requires evidence.
