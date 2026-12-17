# Phase 26 — Database consolidation

Base: Phase 25 R8 local checkpoint `831dfbf2e2283af1f09ea87dd93151d6b8b1feca`.
Candidate, not production-deployed. Phase 24 remains hosted while local phases are accumulated.

## Scope and decisions

| Before | After | Rationale |
|---|---|---|
| competition_attendee_identities | competition_members.attendee_identity_id, identity_linked_at; legacy_competition_identity_id and legacy_competition_code for previously issued records | Membership is already a single row for each occupant and entry. Preserve the old identity PK, code, attendee FK and issue time exactly. Future approved memberships link the existing congress attendee ID; no second personal code. |
| email_attachments | Removed only if empty | No application writer/reader except obsolete Eloquent relation/model. The current sender attaches generated QR/PDF bytes from authorized data without this persistence table. If metadata exists, stop and examine it rather than deleting it. |
| job_batches | Removed only if empty | No application Bus batches or Batchable jobs. The dedicated database email queue, failed jobs, outbox and attempts remain. Laravel's optional batch repository is unsupported in this system; do not invoke batch jobs or batch maintenance commands. |
| evaluation_access_extensions | Removed only if empty; remove nullable submission FK | Retired manual evaluation exception facility. Shared verified email is the active path. |

59 → 55 PostgreSQL public base tables; 29 → 30 migration files. Phase 24 already removed snacks. No additional user-facing version history; internal rules and evidence still require the associated rows. Payment claims and allocations are not interchangeable; registration and competition claims enforce distinct receipt/payment scopes. Privacy evidence documents different consent contexts. Edition-linked versions preserve the published rules under which older submissions were accepted. Access credentials and verification prevent ID-as-secret access. Combining such tables without a careful redesigned contract would be riskier than retaining them; no arbitrary target count.

The migration locks the affected tables, refuses any persisted attachment, batch or evaluation-extension rows, verifies legacy-link counts and exact values before removing the redundant identity table, and uses ordinary DROP TABLE (no CASCADE). Integrity triggers enforce existing eligible congress IDs, preserve issued links and legacy codes, and permit authorized roster removal and replacement as new rows. Existing approved memberships, including the demonstration, retain their legacy code for authenticated tracking, but personnel list/export uses personal congress IDs. A legacy competition membership code remains trackable after email verification; it does not authorize registration. The separate competition submission reference remains necessary.

## Isolated regression and final deployment

The R3 installer checks the exact committed original Phase 26 source, tests PHP/PostgreSQL only on the disposable local database, runs full earlier suites and concurrency checks, then tests a populated Phase 25 synthetic fixture: old and new identity values and member columns must match, unrelated business counts must remain unchanged, a nonempty retired table must refuse migration, issued links must resist direct tampering, and populated rollback must refuse. The new seed must produce 20 approved membership links and zero new legacy codes. All synthetic DDL/data are rolled back; restore the original 13 migrations and 55 empty test tables. Frontend build/types and prior browser fixture checks remain required. No live Brevo, production migration or seed.

The local commit is independent of production. Do not apply migrations, push, or change Railway between local phases. The final deployment guard accepts exact 28 or 29 ledgers and upgrades to 30 under the existing maintenance rules. Release instructions are `apply-30-after-backup` or explicitly owner-authorized `apply-30-without-backup`; earlier flags are not valid. Empty retired-table checks are mandatory. Backup is recommended because rollback on populated issued identities is refused. Clear the instruction before reopening public access and restoring Brevo. No QA allowlist.

Existing 9th-edition demonstration rows are retained. Do not rerun the seed on that edition. The separate Phase 25 mobile-number correction can be run once in the final restricted window. The full final hosted UI acceptance and actual current database catalog/ERD are pending.


## R2 additional retirement and integrity decision

- The access extension model and all relation mappings are removed. The migration refuses any extension row or non-null submission reference. Existing evaluation forms, answers, certificates, access credentials and shared email verification remain intact.
- Competition entry capacity is removed from frontend data, server validation and approval limits, and the column is dropped. Previous non-null values are recorded in the existing immutable audit log under `competition.entry_limit_retired`. Fee nonnegativity and minimum/maximum roster sizes are preserved; congress attendee capacity is unaffected.
- Legacy and final isolated schemas coincidentally both have 55 tables; recovery now distinguishes their exact migration ledgers, not count alone.
- Cross-module payment, policy acknowledgment, evidence and access records retain distinct constraints. Combining them into shared polymorphic tables would require substantial changes to live business logic and is deferred in favor of finishing the project with the verified retirement scope. No claim that the remaining table count is a theoretical minimum.
- R3 applies the R2 additional retirement design to the already committed original Phase 26 source at 74411b9e1e39a03bf9b3f7f79e79fa66516e78fb. It edits only the unpublished consolidation migration, keeping 30 migration files. The owner reported no deployment or ordinary database migration; do not apply R3 if that original consolidation migration has already been applied outside the disposable test database. Prior deployed migrations remain unchanged. Runtime migration and frontend validation remain required.


R4 is the same unpublished migration as R3, with a corrected active demonstration seed. A leftover competition-entry-capacity predicate caused SQLSTATE 42703 after R3 successfully migrated the schema; the historical fixture deliberately retains the original schema. The active seed now rejects stale columns or a retained extension table and no longer reads the removed limit. All regular configuration, fee, size and consent guards remain.
