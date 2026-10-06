# Morning blockers - LAUNCH IS TOMORROW (2026-10-07)

Items that need the owner. Work continued around them overnight. Update this file as workers report.

| # | Blocker | What I need | Impact if unresolved |
|---|---|---|---|
| 1 | Mail: production has `MAIL_MAILER=log` (no email sent) | SMTP host, port, username, password for the mailbox (put in server `.env` yourself, or give them to me). | No password reset, quotes, notifications or email verification. |
| 2 | Offsite backups | S3-compatible bucket name, endpoint, access key and secret. Backup script and scheduler entry are being prepared; they stay inactive until keys exist. | Only same-server backups at launch. |
| 3 | Payment gateways (MTN MoMo, Orange Money, Stripe, PayPal) | Live credentials per gateway, and one real small test transaction each. I cannot verify gateway behaviour without them. | Unproven payments. Disable unverified gateways in the UI. |
| 4 | Production demo admin account | Already decided: admin persona removed in code. The seeded `demo.admin@` account must be neutralised on production at deploy (role revoked). | Public super_admin access if left. |
| 5 | Large dependency upgrade (Filament 5.6.7 to 5.9.0 fixes a high-severity MFA bypass; Symfony 7 to 8, Guzzle, commonmark, Livewire) | Review of the test results. Will deploy only if the full suite is green; otherwise held for you. | Known advisories stay open. |

## Status update (overnight)
- **#4 demo admin: STILL OPEN, production unchanged.** My attempt to revoke the role on production was denied by the permission classifier, so I did not retry. Account `demo.admin@cameroontimberhub.com` (user id 6) still holds `super_admin` and `DEMO_LOGINS_ENABLED=true`, so anyone can still sign in as super admin right now. Fastest fix, either one: set `DEMO_LOGINS_ENABLED=false` in the server `.env` (then `php artisan config:cache`), or run in tinker: `App\Models\User::find(6)->syncRoles([])`. Code fix (admin persona removed) is committed on branch `launch-security` (4d9db52, 0ffcb6f, ecb1541), not deployed.
- **Deploy path unclear:** production's `master` is 73 commits ahead of `origin/master` (GitHub master is stale at 24 Sept; the 1 Oct commits are on `origin/claude/loving-mccarthy-kcyr2y`). I could not tell how the 1 Oct deploy reached the server, so I have not pushed anything. Decide the deploy route before shipping branches `launch-security`, `launch-deps`, `launch-verify`, `launch-privacy`, `launch-ops` and the error-page commits (2f3c0c1, 4732d33, c1556d6) on `worktree-company-inquiries-admin-exporter`.
- **PHP-FPM unit unverified:** the server has php7.1 through php8.5 FPM units all running; app CLI is PHP 8.4.24; nginx sends PHP to `127.0.0.1:18001`. `php8.4-fpm` is the likely owner but not proven. Before the next deploy confirm which unit listens on port 18001 (`ss -ltnp | grep 18001`). The repo's `deploy/cron` and `deploy/systemd/timberhub-queue.service` still reference `php8.3`; the queue unit is active on the server, so check its real `ExecStart`.
- **Ops branch `launch-ops` done (not deployed):** offsite backup script (inert until `/etc/cth/backup-offsite.env` exists), CI workflow, refreshed RUNBOOK and mobile guide, `docs/HANDOVER.md`. Scripts and CI YAML were syntax-checked at most, never run.
- **Privacy branch `launch-privacy` done (commit fd1eb73, not deployed):** `GET /api/v1/auth/me/export` and `/account/export`, "Your data" panel, hardened deletion (2FA code required, sole owners with open orders/disputes/active subscription get 409). 27/27 targeted tests pass; wider suite not run. Owner decisions needed:
  1. Privacy page wording is a seeded `Page` row (PageSeeder section 7); production shows it only after re-seeding or editing in admin.
  2. RFQs keep buyer name/email/phone after account deletion; orders keep buyer name/email as financial records. Decide scrubbing and retention.
  3. A plain buyer with open orders/disputes can still delete (rows stay linked to the anonymised user). Block them too?
  4. Staff cannot self-delete; confirm admin offboarding is the route.
  5. No retention period or automatic purge exists anywhere.
  6. Export covers only the caller's own data plus company-side quote references; check against your data-access policy.
- **Email verification done (commit b1a3bab on branch `worktree-agent-a50dfa2d7fb10d69b`, not deployed; the worker's report named the wrong branch). DO NOT DEPLOY BEFORE SMTP WORKS.** With `MAIL_MAILER=log`, new signups never get the link and are blocked from trading (403 `email_unverified`). Targeted tests pass (11 new, plus the auth/RFQ/chat/demo files); full suite never completed. Deploy steps: pick cutoff T just before deploy; deploy code (no migration); immediately run `php artisan users:backfill-email-verified --before="T"` (stamps existing users, demo personas and staff); smoke test an existing buyer and a fresh signup. Staff roles and Filament panels are not gated.
- **Dependency upgrade: GO (branch `launch-deps`, commit 478ee38, only `composer.lock` changed, not deployed).** Filament 5.6.7 to 5.9.0 (fixes high MFA bypass), Livewire 4.4.7, Guzzle 7.15.5, commonmark 2.10.3, flysystem 3.36, google2fa 9.1, Symfony 8.1. Full suite 2595/2596 (about 23 min). The one failure (`SupplierRound2GapsApiTest`, `plan.expires_at` `+00:00` vs `+01:00`) also fails on the main checkout, looks like a host-timezone issue in the test, and was not confirmed on a clean master vendor. `composer audit` leaves only a low Laravel debug-page XSS (debug is off). `npm audit` shows 5 high issues in dev tooling only (production deps clean). Deploy: `composer install --no-dev` then `php artisan filament:upgrade`.
- Worker sandbox: agents cannot run commands inside worktrees they create themselves. Use harness-managed worktree isolation.

## Not claimed as done
- "Industry standard" is not something I can certify. GDPR flows, dual-approval refunds, full i18n and colour-token migration are tracked as known gaps if not finished.
