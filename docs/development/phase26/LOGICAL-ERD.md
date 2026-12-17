# Phase 26 — Logical ERD for project presentation

Selected main business entities only. See [physical table inventory](TABLE-INVENTORY.md) for all tables. Relationship labels describe business meaning, not every composite constraint. The migration and final PostgreSQL catalog are authoritative for physical keys.

```mermaid
erDiagram
    CONGRESS_EDITIONS ||--o{ REGISTRATIONS : receives
    CONGRESS_EDITIONS ||--o{ COMPETITIONS : offers
    CONGRESS_EDITIONS ||--o{ EDITION_MEMBERSHIPS : assigns
    USERS ||--o{ EDITION_MEMBERSHIPS : serves
    INSTITUTIONS ||--o{ REGISTRATIONS : submits
    REGISTRATIONS ||--|{ PARTICIPANTS : contains
    PARTICIPANTS ||--o{ ATTENDEE_IDENTITIES : receives
    COMPETITIONS ||--o{ COMPETITION_REGISTRATIONS : receives
    COMPETITION_REGISTRATIONS ||--|{ COMPETITION_MEMBERS : contains
    PARTICIPANTS ||--o{ COMPETITION_MEMBERS : joins
    ATTENDEE_IDENTITIES o|--o{ COMPETITION_MEMBERS : confirms
    PARTICIPANTS ||--o{ ATTENDANCE_RECORDS : checks_in
    ATTENDANCE_RECORDS ||--o{ EVALUATION_SUBMISSIONS : qualifies
    EVALUATION_SUBMISSIONS ||--o{ CERTIFICATES : qualifies
    REGISTRATIONS ||--o{ PAYMENT_ALLOCATIONS : receives
    PAYMENT_TRANSACTIONS ||--o{ PAYMENT_ALLOCATIONS : allocates
    COMPETITION_REGISTRATIONS ||--o{ COMPETITION_PAYMENT_ALLOCATIONS : receives
    PAYMENT_TRANSACTIONS ||--o{ COMPETITION_PAYMENT_ALLOCATIONS : allocates
```

The attendee identity is unique for the occupant version. Pending competition members need no issued competition link; approved memberships in the current scheme reference the congress identity. One group registration may contain multiple participants. Attendance records may be voided or replaced, evaluation and certificate records may have historical corrections; current eligibility is constrained in application and database. Distinguish submission references from personal IDs. Infrastructure, private evidence, policy/setting versioning and email are omitted here for presentation only, not from the physical database.

For the complete physical catalog and database-generated foreign key diagram, see [PHYSICAL-ERD.md](PHYSICAL-ERD.md). The archived historical diagrams predate these changes.
