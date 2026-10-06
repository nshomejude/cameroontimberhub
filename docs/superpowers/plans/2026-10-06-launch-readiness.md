# Launch Readiness Audit and Plan (2026-10-06)

Sources: three static read-only agent audits (backend/API, UI/Filament, flows/ops) plus direct checks of
production. Agents ran no tests, no `composer audit` / `npm audit`, no browser pass. Items marked
**verified** were confirmed by me against code or production; the rest are agent claims still to confirm.

Production runs `73466b1` (1 Oct) = local `master`. `origin/master` is stale at `1f01506` (24 Sept):
the 73 newer commits were never pushed to it. Work from `master`, not this worktree branch.

## P0 - must be fixed before launch

| # | Finding | Status | Fix |
|---|---|---|---|
| 1 | **Production sends no email.** `.env` has `MAIL_MAILER=log`. Password reset, quotes, notifications, verification all silently go to a log file. | verified | Choose a provider (SMTP/Mailgun/SES/Resend), set creds, send a test mail, verify SPF/DKIM/DMARC on the domain. **Needs owner: provider + credentials.** |
| 2 | **Public super_admin demo login is live.** `DEMO_LOGINS_ENABLED=true`; `demo.admin@` is a real `super_admin`. Anyone can click in and administer the platform (config/demo.php calls this owner-accepted). Not acceptable once real supplier data and KYC documents are on the platform. | verified | Set `DEMO_LOGINS_ENABLED=false` at launch, or at minimum drop the `admin` persona from the allow-list. **Needs owner decision** (the mobile app demo uses buyer/supplier personas). |
| 3 | **No offsite DB backup, no restore drill.** Local `pg_dump` only (last seen 1 Oct), RUNBOOK:70 open TODO. | partly verified | Pick target (S3/Backblaze/2nd host), add offsite copy + failure alert, restore once into a scratch DB. **Needs owner: target.** |
| 4 | **Email verification not enforced.** `MustVerifyEmail` commented out in `User`; fake-email accounts can trade. | agent claim | Implement verification at registration (web + API), gate trade actions. Depends on #1. |
| 5 | **Payment gateways not proven live.** `.env.example` lacks MTN/Orange/Stripe/PayPal keys; I did not confirm live-mode creds or an end-to-end payment. | unverified | Confirm each gateway's mode in prod, run one real small transaction per enabled gateway, disable the rest in the UI. **Needs owner: which gateways launch.** |

## P1 - fix before or within days of launch

1. Large refunds/credit notes (>100,000 XAF) have no second approver (InvoiceIssuer.php:26 TODO). Implement or accept in writing.
2. No account data export / deletion flow (KYC data held). Add endpoints plus privacy-page text.
3. Agent Ingestion Gateway (Hermes): code exists and is live. Gaps: no admin alert for pending agent submissions, key management is CLI-only, unverified that unmoderated agent listings are excluded from search and sitemap. Verify this before issuing any key.
4. Admin authorization: Filament resources checked all carry some gate except `TimberLotResource`. Confirm its gate; spot-check money resources (Users, Invoices, Orders, PaymentSettings).
5. Failed-job handlers: confirm `DetectLoginAnomaly` and `RecordQuotedPriceObservations` are not queued; add `failed()` if they are.
6. CSP is report-only: review reports, then enforce.
7. No branded 404/419/429/500/503 pages.
8. No CI and no `composer audit` / `npm audit`: run both now, add a CI workflow.
9. No external error tracking or uptime ping; `/up` does not probe DB/Redis/queue. Add a deep health check.
10. Supplier-side messaging in the mobile API (docs say buyer-only; peer session's P1 backlog covers conversations).
11. Peer session's queued backend backlog (supplier quote/order 404 scope bug, `POST /conversations`, `org_type` filter, transformation fields, typed action fields).

## P2 - polish, can follow launch

- Image `alt` text gaps (about 8 files listed in the UI audit); about 951 hardcoded hex colours; thin dark-mode coverage.
- Visual consistency pass (buttons, cards, spacing, empty/error states, contrast): **not yet audited, needs a browser pass.**
- Dead code: `components/bottom-sheet.blade.php` (check `resources/js` first), dead `profile_completion` column (three duplicate completeness implementations, unify on `CompanyCompletenessService`), stub scheduler entry `subscriptions:notify-price-changes`.
- Stale docs: `docs/AUDIT.md`, `MOBILE_APP_INTEGRATION.md`, RUNBOOK (PHP 8.3 vs 8.4, missing `filament:cache-components` / `scramble:clear` steps), about 36 plan files with stale unticked boxes.
- `.env.example`: production-safe defaults, document `DEMO_LOGINS_ENABLED` and gateway keys.
- No CORS config (fine for same-origin and native app; confirm no web client needs it).
- i18n: only about 7 Blade views translated (French).

## Execution order (target: launch tomorrow)

Today, I can do without owner input:
1. Run `composer audit`, `npm audit`, the full Pest suite on `master`; fix failures.
2. Verify P1 #3-#5 against code and fix.
3. Branded error pages, `.env.example` cleanup, deep health endpoint, `filament:cache-components` / `scramble:clear` on prod.
4. Dead-code removal that is provably unreferenced, with tests green.
5. Browser pass on key public pages (desktop + mobile) and fix visible inconsistencies.

Blocked on owner decisions: P0 #1 (mail provider), #2 (demo login policy), #3 (backup target), #5 (gateways).
Then: #4 email verification, deploy, smoke test.

Not credible for tomorrow: full "industry standard" certification, full i18n, full colour-token migration, GDPR flows, dual-approval refunds. Launch with these documented as known gaps.
