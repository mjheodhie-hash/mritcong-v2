# Phase 27 — final usability corrections

## Baseline and release scope

The owner reported Phase 26 R4 committed locally at
`b1ce814cd3e6f838dd83ced4a0ee0390c56a9984`: 150 unit tests
(1,547 assertions), 145 integration tests (9,809 assertions), 39 compiled
Blade files, concurrent registration tests, populated historical upgrade,
dashboard seed checks and refusal cases, eight browser fixture viewports,
and restoration of the original isolated 13-migration/55-table schema.
The hosted release remains Phase 24 (28 migrations). The consolidated
candidate has 30 migration files and 55 application public tables.

Phase 27 changes presentation, not persistence or business rules:
- Compact native select controls for list status/sort, dashboard registration
  type, registration review, attendee status and report filters. Small
  operational decisions and public registration choices retain native radios.
- An existing empty-value "All" choice no longer conflicts with a disabled
  placeholder for lists with more than six options.
- Opening list filters uses the full available row instead of squeezing
  search into a narrow column. Filtering remains collapsible, visible while
  updating, and resettable.
- Institution combobox announces required status and only references the
  listbox while open. Existing matching, Other institution, validation and
  selected institution rules are preserved.
- Remove redundant homepage feature cards and repeated headings. Retain
  individual and bulk registration paths, per-event competition links,
  confirmed-attendee eligibility warning, tracking and organizer contacts.

## Regression and final acceptance

Run the guarded installer from the exact owner checkpoint. It repeats the
full unit, PostgreSQL integration, populated legacy migration, demo seed,
concurrency, Blade, frontend build/types and browser fixture gates. The
Phase 27 test renders the actual ChoiceField with React to verify native
select and radio markup, including required, disabled, selected and empty
options. The representative browser fixture also checks compact controls at
eight device dimensions. Neither a source contract, server-render test nor
a fixture proves all real browser flows. Full hosted manual acceptance is
still required after the consolidated deployment.

No new migration or dependency changes. No changes to production data,
Railway variables, Brevo, acknowledgment rules, permissions, historic
records, attendee IDs, attendance-only QR or per-member verification.
No push in Phase 27.

Phase 28: verify the exact synchronized release inventory, apply the
already-pending Phase 25/26 migrations once under the existing migration
guard, clear the migration instruction, restore public access and
operational Brevo, then run one final manual verification. Do not enable a
QA recipient allowlist or reseed existing records. Use the logical ERD
and table inventory in phase26 for project submission; retain the physical
schema as technical documentation.
