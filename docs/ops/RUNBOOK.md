# Operations Runbook â€” Cameroon Timber Hub

Production host: `www.cameroontimberhub.com` Â· app root `/home/timberhub/htdocs/www.cameroontimberhub.com` Â· runs as user `timberhub` Â· PHP 8.4-FPM Â· PostgreSQL 16 Â· Redis Â· nginx.

SSH: `ssh -i ~/.ssh/cameroontimberhub_deploy root@www.cameroontimberhub.com` (the `timberhub` user has no direct SSH; `sudo -u timberhub` for app commands).

> **Refreshed 2026-10-06.** PHP is 8.4 (CI runs 8.4; `composer.json` allows `^8.3`). **Unverified from this repo:** the exact systemd unit name and PHP binary on the host. Every repo file that names them (`deploy/cron`, `deploy/systemd/timberhub-queue.service`, older runbook text) says the versioned `php8.3` binary, and no commit mentions `php8.4`; production was deliberately not inspected. Before the next deploy run on the host `systemctl list-units 'php*fpm*'` and `ls -l /usr/bin/php8.*`, and use what they print (expected `php8.4-fpm`). If `/usr/bin/php8.3` no longer exists, `deploy/cron` and `deploy/systemd/timberhub-queue.service` (they hard-code `/usr/bin/php8.3`) must be changed to `/usr/bin/php8.4` too, or the scheduler and queue worker stop.

---

## 1. Health & monitoring

| Signal | Where |
|---|---|
| Liveness | `GET /up` (Laravel default â€” 200 = the app booted) |
| Readiness | `GET /up/health` â€” JSON `{status, checks:{database,cache,queue,scheduler}, time}`; **503** if any check fails (`queue` = backlog on the configured connection < 10k; `scheduler` = heartbeat < 3 min old). Point the uptime monitor here. |
| Errors | `storage/logs/errors-YYYY-MM-DD.log` (dedicated `errors` channel, 30-day retention). Every unhandled exception is reported here in addition to the normal log. |
| Daily error digest | Emailed 07:00 to `config('mail.ops_address')` (`MAIL_OPS_ADDRESS`, falls back to `MAIL_FROM_ADDRESS`) by `php artisan ops:error-digest`. |
| Queue health | `php artisan ops:queue-health` runs every 15 min; warns on the `errors` channel when `failed_jobs` grows or the oldest pending job is > 5 min old (worker / outbox-relay starvation). Run it by hand any time for a summary line. |
| CSP violations | `POST /csp-report` logs to the `errors` channel at `warning`. The policy is **Report-Only** today â€” collect a week, then tighten `SecurityHeaders::CSP` and switch the header to enforcing. |
| N+1 lazy loads | `Model::preventLazyLoading()` is on. Throws only in `local`; in production/CI it logs `N+1: lazy-loaded [rel] on [Model]` to the `errors` channel. **Known backlog to fix** (found by the Task A5 audit, low-traffic paths): `Order::rfq` in the reorder/review surface, `Company::plan` in `RfqMatchingService`, `Company::verification` in `ComputeRiskAssessmentsCommand`. The hot-path ones (`Product::images` on every marketplace/search/domestic listing, `TradeAssuranceMilestone::agreement` on milestone confirm) are already fixed. |
| Live smoke | `curl -sI https://www.cameroontimberhub.com/` (expect 200 + the X-* / HSTS headers), `curl -s https://www.cameroontimberhub.com/api/v1/products?per_page=1` (expect `{"data":[â€¦]}`). |

---

## 2. Deploy

Production is deployed by git bundle through `deploy/release.sh` (runs on the server as root). Do not hand-run the old pull/composer chain.

```bash
# locally, from the commit to ship:
git bundle create /tmp/deploy.bundle master
scp -i ~/.ssh/cameroontimberhub_deploy /tmp/deploy.bundle root@www.cameroontimberhub.com:/tmp/deploy.bundle
# on the server: dry run first (preflight only), then the real thing
ssh -i ~/.ssh/cameroontimberhub_deploy root@www.cameroontimberhub.com \
  'cd /home/timberhub/htdocs/www.cameroontimberhub.com && deploy/release.sh --dry-run'
ssh -i ~/.ssh/cameroontimberhub_deploy root@www.cameroontimberhub.com \
  'cd /home/timberhub/htdocs/www.cameroontimberhub.com && deploy/release.sh'
```

Flags: `--dry-run` (preflight only), `--migrate` (dump first via `deploy/backup.sh` if present, else a gzip pg_dump in /root, then `migrate --force`; migrations never run otherwise), `--bundle PATH`, `--domain HOST`.

What it does:
1. Preflight, before touching anything: records `ROLLBACK_SHA`; **detects the FPM unit** by parsing `fastcgi_pass` in the nginx site conf and finding the php-fpm process listening on that port (`ss -ltnp`); php-fpm8.3 maps to `php8.3-fpm` and `/usr/bin/php8.3`. The unit is detected, never hardcoded: the server CLI `php` is 8.4 but the site is served by 8.3, and that mismatch caused the 2026-10-06 outage (Symfony 8 needs PHP >= 8.4.1). It fetches the bundle into `refs/deploy/incoming` (master not moved), runs `composer check-platform-reqs --lock` with the FPM PHP against the NEW `composer.lock`, and `php -l` on changed PHP files. Any failure aborts with nothing changed.
2. Deploy: ff-only pull, `composer install --no-dev` with the FPM PHP (only if composer.* changed), `filament:upgrade`, config/route/view/event caches, `filament:cache-components`, `scramble:clear`, `queue:restart`, restart `timberhub-queue.service`, reload the detected FPM unit.
3. Smoke: `/up`, `/health/deep`, `/login`, `/marketplace` must return 200 (3 tries, ~7s apart).
4. Any step failure or smoke failure auto-rolls back to `ROLLBACK_SHA` (reset, composer install if composer.* differs, caches, queue, FPM reload, re-smoke) and prints a loud report. Migrations are not reverted; restore from the dump if needed.

Helper tests: `bash deploy/tests/test_lib.sh`.


- **Run `deploy/backup.sh` before `migrate --force` â€” required, not optional.** Most migrations are additive, but this release ships **irreversible data migrations**: `2026_10_01_100100_normalise_user_emails_to_lowercase` (rewrites `users.email`), `2026_10_01_130000_backfill_email_verified_at_for_existing_users` (sets `email_verified_at`), `2026_10_01_140000_enable_leads_receive_on_free_plan` (flips the Free plan's `leads_receive`). Their `down()` cannot restore the previous values â€” only the backup can.
- **PostgreSQL extensions (superuser, once, before the first migrate of this release):** the app DB user usually cannot create extensions, so the search-index migration silently falls back to accent-sensitive `lower()` matching. As `postgres`: `sudo -u postgres psql -d cameroontimberhub -c 'CREATE EXTENSION IF NOT EXISTS unaccent; CREATE EXTENSION IF NOT EXISTS pg_trgm;'`. `launch:check` warns if either extension or `ct_unaccent()` is missing.
- `db:seed --class=RolesAndPermissionsSeeder --force` must run on every deploy: staff permissions live in the database, so new permissions/role grants in the seeder only take effect once it is re-run. It is idempotent (`findOrCreate` + `syncPermissions`) and does not touch user role assignments â€” but it resets each staff role's permissions to the seeder matrix, so manual permission edits on those roles in prod are overwritten.
- If a migration is destructive, **take a backup first** (Â§4); use `--migrate` so it is automatic.
- `queue:restart` + a `timberhub-queue.service` restart are both needed: the signal tells running workers to finish and exit, the service restart brings them back with the new code.
- After deploy: `GET /up/health` should be `ok`; `php artisan about --only=cache` should show every cache `CACHED`.

## 3. Rollback

```bash
ssh -i ~/.ssh/cameroontimberhub_deploy root@www.cameroontimberhub.com \
 'cd /home/timberhub/htdocs/www.cameroontimberhub.com && \
  sudo -u timberhub git reset --hard <last-good-sha> && \
  sudo -u timberhub composer install --no-dev --optimize-autoloader && \
  sudo -u timberhub php artisan config:cache route:cache view:cache event:cache && \
  sudo -u timberhub php artisan db:seed --class=RolesAndPermissionsSeeder --force && \
  sudo -u timberhub php artisan filament:cache-components && \
  sudo -u timberhub php artisan scramble:clear && \
  sudo -u timberhub php artisan queue:restart && \
  systemctl reload php8.4-fpm && systemctl restart timberhub-queue.service'
```

(The roles seeder re-syncs staff permissions to the rolled-back code's matrix; `scramble:clear` drops the newer code's cached API docs.)

A migration that ran and now needs reverting: `php artisan migrate:rollback --step=1 --force` **only if** its `down()` is safe. Prefer rolling forward with a fix. Release-specific notes:

- **Data migrations `100100` (email lowercase), `130000` (email_verified backfill) and `140000` (Free plan leads) cannot be undone by `down()`** â€” restore from the pre-deploy backup (Â§4) if the old values are needed.
- **`2026_10_01_110000_allow_transport_rfq_type`**: before rolling it back, every RFQ with `type = transport` must be deleted or converted to another type, otherwise the restored constraint fails.
- **Do not roll back `2026_10_01_100000_make_api_key_metas_company_nullable_for_agent_keys`**: agent (Hermes) keys have no company, so re-adding `NOT NULL` fails or forces deleting those keys. Leave it in place even when rolling back the code.

---

## 4. Backups & restore

**Backup:** `deploy/backup.sh` (installed from `deploy/cron`, daily 02:00) writes `cth-db-<stamp>.dump` (`pg_dump -Fc`) **and** `cth-files-<stamp>.tar.gz` (`storage/app` â€” uploaded documents, certificates, media; excludes framework caches/logs/livewire-tmp) to `/home/timberhub/backups`, keeps `BACKUP_RETENTION_DAYS` (default 14) days, and copies both offsite with `rclone` when `BACKUP_RCLONE_REMOTE` is set. DB-only backups lose every uploaded document â€” always restore both. The **certificate signing key** is inside the files archive when it lives at the default `storage/app/certificates/signing-key.json`; when `CERTIFICATE_SIGNING_KEY_PATH` points elsewhere (e.g. `/home/timberhub/secrets/`), the script copies it to `cth-signing-key-<stamp>.json` (mode 600) next to the archives and offsite. Keep a second copy in the password manager too.

**Offsite (S3-compatible bucket) - `ops/backup-offsite.sh`.** Uploads the newest local set (`cth-db-*`, `cth-files-*`, `cth-signing-key-*`) with rclone (default) or aws-cli, verifies each object (rclone hash check plus remote size equals local size), then prunes remote objects older than `BACKUP_S3_RETENTION_DAYS` (default 30). It is **inert until `/etc/cth/backup-offsite.env` exists** (exit 0 with a notice), so it is safe to deploy before the owner picks a provider.

1. Create the bucket and a key pair scoped to that bucket only. Enable bucket versioning or object lock if the provider offers it.
2. As root: `install -d -m 750 -o root -g timberhub /etc/cth`, then create `/etc/cth/backup-offsite.env` with `chown timberhub:timberhub` and `chmod 600` (the script refuses any other mode). Contents, plain `KEY=value` lines, never committed:
   ```
   BACKUP_S3_ENDPOINT=https://s3.example.com
   BACKUP_S3_BUCKET=cth-backups
   BACKUP_S3_ACCESS_KEY=...
   BACKUP_S3_SECRET_KEY=...
   BACKUP_S3_REGION=auto
   BACKUP_S3_PREFIX=cth
   BACKUP_S3_RETENTION_DAYS=30
   BACKUP_ALERT_EMAIL=ops@cameroontimberhub.com
   ```
3. Install `rclone` (or `awscli` and set `BACKUP_S3_TOOL=aws`). Do not also set `BACKUP_RCLONE_REMOTE` for `deploy/backup.sh`, or the set is uploaded twice.
4. Add to the `timberhub` crontab, after the 02:00 local backup: `MAILTO=ops@cameroontimberhub.com` and `30 2 * * * /home/timberhub/htdocs/www.cameroontimberhub.com/ops/backup-offsite.sh >> /home/timberhub/backups/offsite.log 2>&1`.
5. Run it once by hand as `timberhub`, confirm the objects in the bucket, then run the restore drill below from the **bucket copy**.

**Failure alerts.** Any failure (missing creds, no local set, local set older than 26 h, upload error, hash/size mismatch, prune error) logs `FAILED: ...` to stderr, exits 1 and, if `BACKUP_ALERT_EMAIL` is set and `mail`/`sendmail` exists, mails that address. Cron's own `MAILTO` mails the non-zero exit as a second path. `ops:error-digest` and `ops:queue-health` only read the app's `errors` log channel and cannot see a shell cron job, so they are not used here. Check `tail ~/backups/offsite.log` weekly until an external monitor covers it.

**Restore drill (against a scratch DB, never the live one without a maintenance window).** Run quarterly and after any change to the backup scripts. Run as `timberhub` (or any user with `createdb` rights).

1. Get a set. Local: `ls -t /home/timberhub/backups/cth-db-*.dump | head -1`. From the bucket (preferred, it proves the offsite copy): `rclone copy` the three `cth-*-<stamp>*` objects from `<bucket>/cth/` into `/tmp/drill` (same endpoint/keys as the env file), or `aws --endpoint-url ... s3 cp`.
2. Note live row counts: `psql cameroontimberhub -Atc "select 'orders',count(*) from orders union all select 'companies',count(*) from companies union all select 'users',count(*) from users union all select 'products',count(*) from products"`. Backup counts may be lower than live (drift since the backup), never higher.
3. Create the scratch DB: `createdb cth_restore_test`.
4. Restore: `pg_restore -d cth_restore_test --no-owner --clean --if-exists <dump>`. Warnings about missing roles are fine; any `ERROR` line is not.
5. Verify row counts: run the step-2 query against `cth_restore_test` and compare. Also `select max(created_at) from orders` (should be within about 24 h of the backup stamp) and `select count(*) from migrations` (equals the live count at backup time).
6. Verify files: extract the `cth-files-<stamp>.tar.gz` into `/tmp/files-restore`, list `app/`, open one certificate or document to confirm it is intact, and confirm the signing key is present (inside the archive, or as `cth-signing-key-<stamp>.json`).
7. Optional app-level check: point a throwaway checkout's `.env` at `cth_restore_test` and run `php artisan tinker --execute="echo App\Models\Order::count();"`.
8. Clean up: `dropdb cth_restore_test`, then delete `/tmp/files-restore` and `/tmp/drill`.
9. Record the result in the table below. A drill that was not recorded did not happen.

Record the drill date + row counts here each time one is run:

| Date | Backup file | orders | companies | Result |
|---|---|---|---|---|
| _(pending first drill)_ | | | | |

---

## 5. Common tasks

| Need | Command (`sudo -u timberhub php artisan â€¦`) |
|---|---|
| Clear all caches | `optimize:clear` |
| Rebuild caches | `config:cache route:cache view:cache event:cache && filament:cache-components` |
| Re-run scheduled tasks list | `schedule:list` (verify the outbox relay + digests + queue-health are registered) |
| Check outbox backlog | `php artisan tinker --execute="echo App\Models\OutboxEvent::whereNull('published_at')->count();"` |
| Retry failed jobs | `queue:retry all` (inspect first: `queue:failed`) |
| Verify audit-log integrity | `activitylog:verify-chain` (exit 1 = tampering) |
| Rotate a webhook secret | exporter panel â†’ Webhooks â†’ the subscription â†’ regenerate (shows once) |
| Rotate the AI provider key | two-person + fresh-2FA flow in `/admin` â†’ AI API key changes |

Cron (as `timberhub`, file: `deploy/cron`): `* * * * * cd /home/timberhub/htdocs/www.cameroontimberhub.com && /usr/bin/php8.3 artisan schedule:run >> /dev/null 2>&1` (cron and the systemd unit call the versioned `/usr/bin/php8.3`, so a second PHP install or `update-alternatives --set php â€¦` cannot silently switch versions) â€” **this must exist** or the outbox relay, digests, badge expiry and queue-health all stop silently. Verify: `crontab -l -u timberhub`; `/up/health` reports `checks.scheduler: false` (503) when the every-minute `ops:scheduler-heartbeat` is > 3 min stale.

Queue worker (unit file: `deploy/systemd/timberhub-queue.service`): `systemctl status timberhub-queue.service` â€” must be `active (running)`. Logs: `journalctl -u timberhub-queue -n 100`.

### RFQ "open request" distribution (config `timber.rfq.*`)

- **Auto-approve** (`RFQ_AUTO_APPROVE_LOW_RISK`, default `true`): when a buyer confirms their email and `RfqRiskService` raised no flags (spam_score 0), the RFQ is approved without staff. Flagged RFQs stay `new` for triage.
- **Auto-route on approval** (`RFQ_AUTO_ROUTE_ON_APPROVAL`, default `true`): every approval (staff or auto) routes the RFQ to all matching suppliers from `RfqMatchingService` (verified, handle the species, RFQ-type targeting, plan `leads_receive` on), at most `RFQ_AUTO_ROUTE_MAX` (default 30). Suppliers get `RfqRoutedToExporter`, the buyer gets the "sent to N suppliers" email. Staff can still route extra companies from Admin â†’ RFQs (already-routed companies are skipped). Failures are logged to the `errors` channel and never undo the approval.
- **Buyer requests board**: suppliers also see matching approved RFQs not routed to them (exporter panel â†’ Buyer requests; API `GET /api/v1/supplier/rfq-board`) without buyer contact details; quoting self-routes them.
- **Who receives leads** is controlled only by the plan's "Receive RFQ leads" toggle in Admin â†’ Plans (Free plan: on at launch). Turning it off stops routing and empties that plan's board. To pause all automatic distribution set `RFQ_AUTO_ROUTE_ON_APPROVAL=false` and/or `RFQ_AUTO_APPROVE_LOW_RISK=false`, then `config:cache`.

---

## 5a. Go-live checklist

Work through in order on the production host. Every step is re-runnable.

1. **Environment** â€” copy the commented *PRODUCTION* block at the bottom of `.env.example` into `.env` and fill it in: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://www.cameroontimberhub.com`, `APP_KEY` (generate **once**, store in the password manager), `TRUSTED_PROXIES` (loopback for nginx on the same host; the Cloudflare/LB CIDRs or `*` if traffic comes through one), `SESSION_SECURE_COOKIE=true`, `QUEUE_CONNECTION=redis`, `MAIL_MAILER=smtp` + real SMTP creds + `MAIL_FROM_ADDRESS` on our domain, `MAIL_OPS_ADDRESS`, `DEMO_LOGINS_ENABLED=false`, `STAFF_REQUIRE_2FA=true`, `CONTACT_INBOX`.
2. **Schema + reference data** â€” `php artisan migrate --force` then `php artisan db:seed --force` (in production this runs **only** `ReferenceDataSeeder`: roles/permissions, plans, tax rules, document types, species, pages, glossary â€” no users, no demo data). Never run `DemoDataSeeder` (it refuses in production).
3. **First admin** â€” `php artisan admin:create you@cameroontimberhub.com --name="Your Name"` â†’ emails a password-reset link (use `--show-password` only if mail is not working yet, and change it at once). Lowercases the email; promotes an existing user instead of duplicating.
4. **Second admin** â€” repeat for a second person. Two-person controls (payment credentials, AI key, approvals) cannot be completed by one admin.
5. **2FA enrolment** â€” both admins sign in, enrol TOTP 2FA, store recovery codes offline.
6. **Files** â€” `php artisan storage:link`; `php artisan certificates:generate-signing-key` (once; **back up the key file** â€” losing it invalidates certificate verification).
7. **Workers** â€” `mkdir -p /home/timberhub/backups` (as `timberhub`; the cron backup line logs there), then install `deploy/systemd/timberhub-queue.service` (enable --now) and `deploy/cron` (scheduler + backup). Both use `/usr/bin/php8.3` â€” check it exists (`ls -l /usr/bin/php8.3`). Wait 1 min, then `curl -s https://www.cameroontimberhub.com/up/health` must show every check `true`.
8. **Caches** â€” `php artisan config:cache route:cache view:cache event:cache && php artisan filament:cache-components`.
9. **Backups** â€” run `deploy/backup.sh` by hand once; set `BACKUP_RCLONE_REMOTE`; do the restore drill in Â§4 and record it in the table.
10. **Gate** â€” `php artisan launch:check` must exit 0. It fails on: debug on, log/array mailer, placeholder from-address, non-https `APP_URL`, insecure session cookie, sync queue, demo logins (config, Pennant row, or the demo admin account), unseeded roles/plans, no super_admin, missing storage link or signing key. It also fails in production when `STAFF_REQUIRE_2FA` is not true. It warns on: one admin only, any super_admin/admin without confirmed 2FA, blank `TRUSTED_PROXIES` (current value is printed), `SIGNUP_CARBON_ENABLED=true`, blank/placeholder `CONTACT_INBOX`, `MAIL_OPS_ADDRESS` unset (falls back to the from-address), missing `unaccent`/`pg_trgm`/`ct_unaccent()`, `timberhub-queue` not active (only where `systemctl` exists), scheduler heartbeat stale/never seen, old pending jobs, no payment gateway configured. It prints `API_REQUIRE_TERMS_ACCEPTED` for information (keep `false` until every live mobile build sends `terms_accepted`).
11. **DNS / TLS** â€” A/AAAA records for apex + `www`, valid certificate (auto-renew), httpâ†’https redirect in nginx; confirm `Strict-Transport-Security` appears on an https response (it only does once `TRUSTED_PROXIES` is right behind a TLS-terminating proxy).
12. **Mail deliverability** â€” SPF (`v=spf1 include:<provider> -all`), DKIM (provider key published), DMARC (`v=DMARC1; p=quarantine; rua=mailto:â€¦`). Send a password reset to a Gmail and an Outlook address and check headers show `spf=pass dkim=pass dmarc=pass`.
13. **Payments** â€” enter live gateway credentials in `/admin` (two-person). Mobile-money callbacks are re-verified against the provider's status API (Orange `transactionstatus`, MTN `requesttopay/{ref}`), so a forged callback cannot complete a payment. Do one real low-value payment per gateway.
14. **Driver accounts** â€” field checkpoint capture (`/logistics/shipments/{waybill}/checkpoint`) now requires a signed-in user who is a member of the shipment's carrier company or the order's supplier company (`ShipmentService::canRecordCheckpoints()`). Drivers therefore need their own login, added as a user of that company (exporter panel â†’ team) **before** they go on the road; holding a waybill number alone no longer works. Offline captures by a signed-out driver are not accepted.
15. **Email-lowercase migration** â€” after `migrate`, check the log for `users.email has case-insensitive duplicates; lower(email) unique index NOT created.` (`grep -n "case-insensitive duplicates" storage/logs/laravel*.log`). If present, the listed accounts were left untouched and the unique index is missing: merge/rename the duplicates by hand, then re-run the migration (`migrate:refresh --path=database/migrations/2026_10_01_100100_normalise_user_emails_to_lowercase.php --force`, or create the index manually).
16. **Carbon signup stays off** â€” keep `SIGNUP_CARBON_ENABLED=false` until an admin CarbonProject review resource exists in `/admin`; without it a carbon project cannot move past Submitted. The public "Carbon Projects" nav/footer links stay hidden while the flag is off and no project is listed (count cached 10 min).
17. **Monitoring** â€” uptime monitor on `https://www.cameroontimberhub.com/up/health` (alert on non-200, 1-min interval); the daily `ops:error-digest` reaches `MAIL_OPS_ADDRESS`.

### Launch day sequence

The one-pass order for go-live day (details in the checklist above):

1. **Backup** â€” `deploy/backup.sh` (as `timberhub`); confirm the `cth-db-*`, `cth-files-*` (and `cth-signing-key-*` if applicable) files exist.
2. **Superuser pre-step** â€” `sudo -u postgres psql -d cameroontimberhub -c 'CREATE EXTENSION IF NOT EXISTS unaccent; CREATE EXTENSION IF NOT EXISTS pg_trgm;'`
3. **Pull** â€” fast-forward `origin/master` (as in Â§2).
4. **Dependencies** â€” `composer install --no-dev --optimize-autoloader`
5. **Migrate** â€” `php artisan migrate --force` (then check the log for the email-duplicates warning, step 15).
6. **Seed roles** â€” `php artisan db:seed --class=RolesAndPermissionsSeeder --force` (first install: `php artisan db:seed --force` for all reference data).
7. **Caches** â€” `config:cache route:cache view:cache event:cache`, `filament:cache-components`, `scramble:clear`.
8. **Restart workers** â€” `php artisan queue:restart`, `systemctl reload php8.4-fpm`, `systemctl restart timberhub-queue.service`.
9. **Gate** â€” `php artisan launch:check` must exit 0; read every warning.
10. **Smoke URLs** â€” `curl -sI https://www.cameroontimberhub.com/` (200 + HSTS), `/login`, `/register`, `/marketplace`, `/cameroon-timber-suppliers`, `/request-quote`, `/admin/login`, `/api/v1/products?per_page=1` (`{"data":[â€¦]}`), `/up/health` (all checks `true`).
11. **Admins** â€” `php artisan admin:create <first>@cameroontimberhub.com --name="â€¦"`, then the **second** admin; both sign in and enrol TOTP 2FA (recovery codes offline).
12. **Staff roles** â€” in `/admin` â†’ Users, assign `finance_officer` and `billing_officer` to the people doing payment approval / invoicing.
13. **Admin settings** â€” configure mail and payment gateway settings in `/admin` (two-person for credentials); send a test password reset.
14. **Hermes agent key** â€” `php artisan agent:create-key hermes`; hand the printed token to the Hermes operator over a secure channel (shown once).
15. **Monitor** â€” watch `https://www.cameroontimberhub.com/up/health` (uptime monitor, 1-min interval) and `storage/logs` for the first hours.

---

## 6. Rate limits (as configured in `AppServiceProvider::registerRateLimiters()`)

| Limiter | Applies to | Limit |
|---|---|---|
| `api-login` | `POST /api/v1/auth/login` | 5/min/IP + 5/min/email |
| `api-register` | `POST /api/v1/auth/register` | strict per-IP |
| `api-rfq` | `POST /api/v1/rfqs` | per-user |
| `api-rfq-verify` | RFQ resend-verification | own budget |
| `api-decision` | quote accept/decline, dispute, milestone confirm | 10/min + 120/hr per user |
| `api-key` | whole `/api/v1` group | plan-tier: basic 30 / standard 60 / elevated 300 per min; unauth 60/min/IP |
| `rfq-submit`, `rfq-step` | web RFQ wizard | per-IP |
| `receipt-verify`, `certificate-verify`, `checkpoint-track` | public verification pages | 10/min/IP |
| `inquiry-submit` | company inquiry form | 8/hr/IP |
| `app-notify` | mobile-app launch notify | tiny burst |
| `demo-login` | one-click demo personas | 6/min/IP |
| `message-send`, `message-start` | in-thread messaging | 20/min, 30/hr |
| `order-upload`, `order-review`, `chat-*` | order docs / chat commerce | 5â€“12 per window |
| `csp-report` | `POST /csp-report` | 60/min/IP |
| `session-write` | locale switch, RFQ shortlist add/remove | 60/min/IP |

---

## 7. Escalation â€” blocked work

Items that cannot ship without an owner/legal decision (see `docs/GAP_PLAN.md` and `docs/superpowers/plans/2026-09-10-production-readiness.md`):

| Item | Who decides |
|---|---|
| Error-tracking sink (Sentry vs. self-hosted) | owner â€” until then the `errors` channel + daily digest is the mechanism |
| Offsite backup target | owner + hosting |
| Payment provider (billing engine) | owner â€” manual admin plan assignment for now |
| Forest Sponsorship (offer it at all?) | COSUMAF / CEMAC counsel |
| PEFC API access | someone must apply at pefc.org |
| Live GPS tracking (Traccar infra + devices) | owner + logistics partner |
| Price-index data product publication | CEMAC competition-law review + published methodology |

---

## 8. Uptime alerting and PHP version guard

### Uptime check (`ops/uptime-check.sh`)

Polls `/up` and `/health/deep` (10s timeout each). After 2 consecutive failures it sends ONE alert (email and/or webhook); when the site recovers it sends ONE `RECOVERED` message. State is kept in `/var/tmp/cth-uptime.state`.

1. Create the env file (root-owned, mode 600 or 400, the script refuses anything else):

   ```bash
   sudo mkdir -p /etc/cth
   sudo tee /etc/cth/uptime.env >/dev/null <<'EOF'
   UPTIME_ALERT_EMAIL=ops@example.com
   UPTIME_ALERT_WEBHOOK=https://hooks.example.com/xxxx   # optional
   EOF
   sudo chmod 600 /etc/cth/uptime.env
   ```

2. Cron (every minute), e.g. `/etc/cron.d/cth-uptime`:

   ```
   * * * * * root /var/www/cameroontimberhub/ops/uptime-check.sh >>/var/log/cth-uptime.log 2>&1
   ```

   Needs `curl` plus `mail` or `sendmail` on the server. If `/etc/cth/uptime.env` is missing the script prints a notice and exits 0 (inert).

3. Tests: `bash ops/tests/uptime-check.test.sh`.

**Limitation:** a script on the same server cannot report that the server itself is down (or that cron/mail is dead). Still set up an external monitor (UptimeRobot, BetterStack, etc.) on `https://www.cameroontimberhub.com/up` with email/SMS alerting. Treat this script as a secondary signal.

### PHP version guard

Production runs PHP 8.3; `composer.json` pins `config.platform.php` to `8.3.0` so Composer never locks packages needing newer PHP. Guards: `tests/Unit/PlatformPinTest.php` (fails locally if `composer.lock` needs more than the pin) and CI runs the suite on PHP 8.3 and 8.4 plus `composer check-platform-reqs --no-dev` on 8.3. Mark the 8.3 job as required in branch protection. Raise the pin only after production PHP is upgraded.
