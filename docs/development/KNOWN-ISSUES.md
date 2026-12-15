# Known issues and verification gaps

- Phase 12 resolved observed startup, configuration and Brevo authorization failures. Historical root cause was not proven. Keep diagnostic guards.
- Password reset inbox receipt was verified before Phase 14. Phase 14 adds a styled reset action and message frame; actual Gmail/Outlook/mobile rendering and new-template delivery remain unverified. Provider-rewritten sender address and NULL delivered_at are provider/domain and delivery-status reporting review items, not corrected by styling.
- Phase 13 passed 264 tests and 14 hosted smoke checks. Full browser/device/accessibility, actual cross-role journey, storage/network failures and parallel multi-session HTTP tests remain outstanding. Use isolated synthetic data.
- Phase 14 adds camera recovery and stops streams on hidden/pagehide; permission prompts, device list availability, camera switching, and physical scanning depend on browser/device support. Actual scanner must be tested. A pending scan already submitted may still complete after camera stop; verify server records before retrying. Test camera mode does not record attendance.
- Certificate name preview is approximate and cannot guarantee PDF typography or placement. Check generated PDF, QR and name size on synthetic records. No change to server renderer or upload constraints.
- Session locks cover listed routes sharing a session with a finite lease. Separate-session approval/capacity races still rely on database guards. Phase 15 must test operational volume and saturation.
- Report selection limit 50 IDs, XLSX cap 10,000 and printable cap 2,000 require analytics/performance review. No increase without tests. No new export behavior in Phase 14.
- Historical snack checkpoint operations remain disabled. No changes to that policy.
- Legacy QA/Resend cleanup requires Phase 16 audit. No production recipient allowlist required. Preserve existing operational mail safeguards.
- Source reconstruction from sanitized Phase 11 archive + Phase 12/13 patches omits some actual committed binary fixtures and .npmrc. User's complete exact Git commit remains authoritative. Full PHP 8.5/Pest/Blade/PostgreSQL, TypeScript type check, frontend build and real browser rendering are pending in the user's environment; offline tests and syntax checks are not equivalents.
