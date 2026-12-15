# Known issues and verification gaps

- Phase 12 resolved the observed startup, mail configuration and authorization failures. Exact historical root cause of failed replacement containers was not proven. Do not remove diagnostic guards.
- Password reset receipt is verified, but its plain layout, provider-rewritten sender address, and NULL delivered_at remain presentation/provider-reporting review items. Other email kinds still require functional acceptance. No production synthetic messages.
- Phase 13 static review found and addresses selected input, stale eligibility, session overlap and invalid mail timestamp risks. It does not establish an exhaustive security audit or production concurrency guarantee. Browser, camera permissions, physical scanner, accessibility, actual cross-role workflow, storage/network failure and parallel multi-session tests remain pending. Use isolated staging/local data.
- Session locks cover listed routes sharing a session, with a finite lease. Separate-session capacity/approval races still rely on existing database guards; real parallel end-to-end load is outstanding. Phase 15 must test operational volume and saturation.
- Report selection limit 50 IDs, XLSX cap 10,000 and printable cap 2,000 require separate analytics/performance review. No increase without tests.
- Historical snack checkpoint operations are disabled intentionally. Do not treat legacy tables as active functionality.
- Legacy QA/Resend cleanup requires dependency and security audit in Phase 16. No production recipient allowlist is required; do not delete working authorization safeguards merely because names contain QA.
- Shared source archive omitted committed binary fixtures and .npmrc; installer uses full local Git archive. PHP 8.5, Composer, PostgreSQL, Windows PowerShell and npm dependencies are not available to the package builder; full installer, Pest, Blade compilation and frontend gate pending.
