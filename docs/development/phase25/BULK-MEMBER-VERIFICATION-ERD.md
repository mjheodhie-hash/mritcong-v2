# Phase 25 R4 ERD supplement

The existing complete Phase 24 schema and historical diagram remain the baseline; this supplement documents the changed relationship and gate. No new public table is introduced.

```mermaid
erDiagram
  CONGRESS_EDITIONS ||--o{ REGISTRATIONS : contains
  REGISTRATIONS ||--|{ PARTICIPANTS : reserves_slots
  PARTICIPANTS ||--o{ ATTENDEE_IDENTITIES : occupant_history
  PARTICIPANTS ||--o{ QR_CREDENTIALS : individual_ticket
  REGISTRATIONS ||--o{ QR_CREDENTIALS : registration_scope
  PARTICIPANTS ||--o{ EMAIL_MESSAGES : verification_and_confirmation
  REGISTRATIONS ||--o{ EMAIL_MESSAGES : delivery_scope
  QR_CREDENTIALS ||--o{ EMAIL_MESSAGES : confirmation_attachment
  PARTICIPANTS ||--o{ ATTENDANCE_RECORDS : attendance
  PARTICIPANTS {
    bigint id PK
    bigint registration_id FK
    int occupant_version
    string email
    boolean bulk_verification_required
    timestamptz bulk_email_verified_at
    char bulk_email_token_hash
  }
  ATTENDEE_IDENTITIES {
    bigint participant_id FK
    int occupant_version
    string attendee_code UK
  }
  EMAIL_MESSAGES {
    bigint participant_id FK
    bigint registration_id FK
    int occupant_version
    string kind
    string status
    string payload_ciphertext
  }
```

```mermaid
flowchart TD
  A[Bulk submission accepted] --> B[Personal invitation]
  A --> C[Committee reviews payment and roster]
  B --> D[Member confirms email]
  C --> E{Roster approved and email verified?}
  D --> E
  E -- No --> F[Wait for outstanding condition]
  E -- Yes --> G[Issue personal attendee ID and attendance QR once]
  G --> H[Queue personal confirmation]
```

The attendee identity is unique per participant/occupant. A partial unique index protects non-null verification hashes. Proof is invalidated on occupant/email change. Invitation records use email kind bulk_member_verification and must bind a member, registration and occupant, not a QR or a personnel user. The same confirmed predicate drives attendance, eligibility and confirmed-person reports. Historical attendees remain grandfathered; reservations/capacity remain based on roster slots, not confirmed people.
