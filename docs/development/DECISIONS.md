# Development decisions

| Decision | Rationale |
|---|---|
| Continue from Phase 11 commit c2b683c | Preserve existing verified source and history. |
| Retain Brevo, Laravel, Supabase, Railway | Current implemented stack, not older Resend plan. |
| No schema changes in Phase 12 | Current issue is runtime configuration and diagnostics. |
| Both mail variables absent permits restricted website startup | Existing behavior; mail and invitations must remain disabled. Partial or invalid configuration blocks startup. |
| Compare shell-selected email mode and raw process values to Laravel configuration | Prevent silently starting with mail disabled after requested activation. Never print values. |
| Preflight and worker use the same privilege-drop setup | Reduce user/HOME/environment differences; not proof that this was the original root cause. |
| Provider check is explicit, read-only and outside startup | No provider network dependency during boot; no automatic message or retry. |
| Preserve cutoff, rolling budget, current-edition and recipient guards | Avoid historical, duplicate or unintended messages. |
| Package is a guarded patch over exact local HEAD | The shared source ZIP omitted several tracked spreadsheets, storage placeholders and .npmrc; the local committed source is authoritative. |

## Phase 13

| Decision | Rationale |
|---|---|
| Continue from synchronized Phase 12 `e3eb83f` | Successful local and hosted evidence. |
| Keep public website and operational Brevo configuration | No environment edits or recipient allowlist required for routine phases or Phase 18. |
| Share contact, token and lifetime checks | Prevent malformed input conversion and inconsistent validation. |
| Serialize selected session-changing routes with 60-second lease / 10-second wait | Reduce overlapping form/session updates; timeout returns safe conflict response. Not a global concurrency guarantee. |
| Recheck public challenge eligibility under current-edition lock | Reject stale/closed forms and changed evaluation/lookup authorization. |
| Phase 13 decision: disable retired snack operations | Superseded by Phase 24 R2: remove empty retired schema with a guarded forward migration; preserve attendance and refuse nonempty historical claims. |
| Keep schema and locked dependencies | Targeted fixes; unrelated redesign and load work deferred. |

## Phase 14

| Decision | Rationale |
|---|---|
| Continue from synchronized Phase 13 `0acf47b` | 264 tests and verified public production. |
| Refine existing shared interface rather than replace the design system | Preserve published branding, familiar workflows and role permissions. |
| Add collapsible navigation groups, keeping current group and desktop icon links available | Easier scanning without hiding active or authorized navigation. |
| Pause camera on page departure/hidden state; refresh devices manually | Prevent abandoned streams and stale device errors; no background scanning or automatic attendance. |
| Allow local sample names and reset placement | Reduce repetitive template setup; browser preview is approximate, issued PDF remains authoritative. |
| Use a responsive HTML frame and reset action, preserve plaintext and stored version binding | Better email appearance without altering recipients, token, expiry, attachments or provider policy. Default text branding adds no remote assets; existing published logo remains optional. |
| No schema, dependency, queue, recipient allowlist or production environment changes | Keep scope limited to UI and message presentation. |

## Phase 15

| Decision | Rationale |
|---|---|
| Exact Phase 14 synchronized baseline | User confirmed deployment. Manual acceptance deferred, not waived. |
| Separate reference report from participant record report | A multi-person bulk roster contributes one reference/registration count, not N references. |
| Share occupant predicates and filtered analytics scope | Match current, non-voided attendance, evaluation and certificate chain; avoid counting obsolete records. |
| Use grouped counts and correlated aggregates | Reduce repetitive dashboard scans and two extra SQL statements per competition export row. No unmeasured speed guarantee. |
| Allow-list report projection separate from row selection | Same chosen columns in CSV, XLSX and print without permitting arbitrary SQL/PII. Existing default columns and limits preserved. |
| Preserve competition authorization | Competition Committee exports matching entries; admin aggregate dashboard remains read-only, not an expansion of operational competition.view. |
| No schema, dependency, queue or environment changes | Retain current Railway/DB/operational Brevo safeguards. |
| Schedule remaining workflow refinements before Phase 18 acceptance | Consent, role scoping and duplicate handling require integrated regression rather than a rushed unsafe UI bypass. |

## Phase 16

| Decision | Rationale |
|---|---|
| Separate committee audit route; retain Administrator audit route | Server-side current assignment, recorded role, edition and operational module scope; same data scope for list and counts. Unknown historical role is not guessed. |
| Keep initial privacy gate and require final linked agreement | Email verification and roster uploads process data before final submission. Versioned consent must precede processing; disabled final action alone is not enough. |
| No homepage privacy document props, no generic competition button | Only applicable workflows expose linked notices; each eligible published competition has its own action. |
| Eight-column roster uploads; historical readers unchanged | Require conditional student and Other role details while preserving prior evidence. |
| Repeat batch-wide email collision check under existing edition transaction | Representative contact is not an attendee identity; preview is not a reservation. |
| Explicit recipient-facing rejection reason, encrypted with the outbox | Mandatory content must reach the verified contact without leaking historic internal notes; identify ineligible roster positions without unrelated PII. |
| Preserve QA-only test fixtures; no production recipient list | Production operational mode, guardrails and cutoff are retained. No dependency/schema/env changes. |

- Phase 17 is deliberately documentation-only from the verified Phase 16 checkpoint. Editable domain ERD is a source-based map, not an introspected hosted schema. Prior local regression results are not newly executed tests. G01 post-submission competition roster correction decision remains outstanding, with separate controlled design/test plan; no direct edit workaround. Official acceptance after Phase 18 and explicit user approval before Phase 19.

## Phase 18 candidate decisions
- Amend pending/on-hold competition rosters only; same event, institution, approved attendee and unchanged amount due. Reason, private authorization PDF, revision check and edition lock, audit actor/member references/policy hashes; preserve originals and require fresh review. Do not reopen approved entries or reconcile changed payments without separate design and explicit approval.
- Keep no new schema/dependencies/config; no operational message merely for amendment. Final decision uses existing authorized workflow delivery. Do not claim release without actual local gate, backup/restore and owner sign-off.

## Phase 23 candidate decision

Treat a pending approved-entry proposal as an attendee reservation within the same competition for all member-claiming paths under the existing edition lock. Share the preexisting amendment predicate rather than add state, schema or a new personnel step. Stale proposal reservations are released by an authorized final decline, not by silently editing/deleting a proposal. Maintain original approved entry and settlement hold boundaries. Extend existing tests and one synthetic scenario; no production maintenance now. Phase 24 consolidated manual acceptance remains last.

- Phase 24 owner expressly accepts project-only migration without verified backup/recovery; the prior backup path remains available and preferred for real operations. Never falsely claim backup confirmation. Owner selected the currently empty 9th edition (ID 3) as a disposable demonstration only. Preserve all other editions and use explicit empty-target and configuration guards; add a demonstration label, never use that edition for genuine operations.

Phase 25: attendee ID is a roster identifier, not proof of authorization. Keep verified representative email, explicit authority declaration and committee review. Retire temporary code issuance; no migrations.

- Phase 25 R2: see [workflow and design refinement](phase25/WORKFLOW-AND-DESIGN-REFINEMENT.md) for the consolidated UI, attendee ID, consent, demonstration phone repair and acceptance requirements.

Phase 25 R4: preserve legacy participants and use one-use, no-fixed-expiry inbox links for new bulk occupants. Confirmed-person eligibility requires both roster approval and verified current email. Group reservation and personal attendee identity stay separate.

## Phase 26 — database consolidation

Consolidate competition membership identity into competition_members, preserve previous code/id/time/FK, use original congress attendee IDs for new membership. Drop job_batches and email_attachments only when empty. Preserve independent payment, privacy and historical evidence.

Phase 26 R2: retire unused manual evaluation exceptions only with empty history, preserve prior competition entry limits in append-only system audit evidence, remove active per-competition entry capacity, and retain distinct active payment and consent constraints.

R3 delivers the same additional retirement design as R2, but as a delta from the locally committed and not deployed original Phase 26. The existing unpublished migration is revised rather than adding a redundant production migration.


## Phase 27 — final usability

Use compact native selects for filtering/sorting while keeping radio groups for small operational choices. Preserve a selectable empty “All” value; no duplicate disabled placeholder. Remove redundant homepage feature descriptions rather than adding new sections.


## Phase 29

Keep archived data, audit evidence and consent snapshots; hide unnecessary interface wording rather than deleting records. The owner subsequently authorized date editing with existing attendance, evaluation and certificate evidence; preserve every existing record, timestamp and issued file. Homepage preview shares the real component with isolated unsaved colors and non-operational links.

- Pre-upload guidance is a UI acknowledgment only, not new privacy consent or a new backend precondition. The first file picker unlocks when the guide is continued, supports reopening, and retains the original server-side parser, duplicate checks, prior email/privacy gates and final submission acknowledgment. Education, program/strand and year are independently optional free text, for all roles. Retain original values and column limits. Report filters use distinct stored values with missing-value handling. Role remains case-insensitive in roster uploads. Example emails use the reserved .invalid domain and are never delivered.
