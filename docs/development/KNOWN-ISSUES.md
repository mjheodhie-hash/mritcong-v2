# Known issues and verification gaps

- Phase 11 replacement deployments reported generic invalid Brevo/queue configuration. Active deployment lacks required mail variables; dashboard changes pending. Exact failure on replacement containers remains unknown; Phase 12 reports individual failed conditions. Do not bypass guard.
- Provider key authorization, active sender, actual transactional acceptance, inbox delivery and worker lifetime require hosted evidence. HTTP 200 alone does not establish email readiness.
- Review pending Railway changes (including deployment source branch) before deployment. Preserve prior working release and record IDs.
- Source handover excluded XLSX files including binary regression fixtures. Installer uses exact local Git archive, checks the referenced fixtures and retains all other committed templates; uploaded CSVs are synthetic references only.
- Complete role/public workflow, mobile/browser, camera, certificate, table selection/export and concurrency review remains open. Existing report selection limit of 50 IDs, XLSX limit of 10,000, printable limit of 2,000 are review candidates, not Phase 12 changes.
- Legacy QA and Resend dependency cleanup needs a separate dependency and security audit. Do not delete safeguards solely because names contain QA.
- Local build environment used for package creation lacks PHP 8.5, Composer, PostgreSQL and PowerShell; full installer execution, Pest, Blade compilation, Docker and hosted verification are pending.
