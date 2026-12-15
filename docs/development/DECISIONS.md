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
