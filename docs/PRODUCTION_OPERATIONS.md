# Production Operations Runbook

This runbook covers production configuration, deployment, backup, and restore for Finance Tracker.

## 1. Required production environment

Set these values in the production environment. Do not commit the real `.env` file.

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_KEY=base64:<generated key>
APP_URL=https://your-domain.example
LOG_LEVEL=warning
SESSION_DRIVER=database
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax
DB_CONNECTION=mysql
DB_HOST=...
DB_PORT=3306
DB_DATABASE=finance_tracker
DB_USERNAME=...
DB_PASSWORD=...
CACHE_STORE=database
QUEUE_CONNECTION=database
FILESYSTEM_DISK=local
```

- Generate `APP_KEY` once per environment with `php artisan key:generate --show` and store it in the secret manager. Losing it makes encrypted AI keys unreadable.
- `AppServiceProvider::hardenProduction()` forces `app.debug=false`, secure session cookies, and HTTPS URL generation when `APP_ENV=production`. Keep `APP_DEBUG=false` in the environment as well.
- AI provider keys may be set with `AI_API_KEY` or saved per user. User keys are encrypted at rest and masked in responses and admin screens.
- Set `AI_API_ENDPOINT` to a public HTTPS URL only. Local and private addresses are rejected, including hostnames that resolve to private IPs.

## 2. Release steps

Run these commands on the server after deploying the new code:

```bash
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan filament:optimize
```

- Back up the database and receipt files before `php artisan migrate --force` (see section 4).
- In production, Laravel blocks destructive database commands through `DB::prohibitDestructiveCommands()`. Do not run `migrate:fresh`, `migrate:reset`, or seeders on production data.
- Build frontend assets in CI or before release with `npm ci && npm run build`. Commit or upload the built `public/build` directory if the server does not build assets.

## 3. Web server, scheduler, and queue

- Serve the app only over HTTPS. Terminate TLS at the load balancer or web server. If a trusted reverse proxy terminates TLS, configure trusted proxies in `bootstrap/app.php` and verify generated URLs use `https://`.
- Point the web server document root at `public/`.
- Ensure `storage/` and `bootstrap/cache/` are writable by the web user, and `storage/app/private` / `storage/app/public` are writable for uploads and receipts. Run `php artisan storage:link` if receipt public URLs are needed.
- Add the Laravel scheduler to cron:

```cron
* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
```

Scheduled tasks:

- `finance:post-recurring` runs daily at 06:00 and posts due recurring transactions.
- `sitemap:generate` runs daily at 00:00.
- A scheduler heartbeat runs every minute for the admin system-health page.

- No queued jobs are defined in the current application. Keep the `database` queue connection ready; if queue jobs are added later, run a supervised worker:

```bash
php artisan queue:work --tries=3 --timeout=90
```

## 4. Backup procedure

Back up both the database and uploaded files. Keep backups encrypted and access-restricted. Test a restore regularly on a non-production environment.

### Database

Use the database engine's native tool. Examples:

```bash
# MySQL / MariaDB
mysqldump --single-transaction --routines --triggers \
  -h "$DB_HOST" -u "$DB_USERNAME" -p "$DB_DATABASE" \
  | gzip > "backups/finance-tracker-$(date +%F-%H%M).sql.gz"

# PostgreSQL
pg_dump -Fc -h "$DB_HOST" -U "$DB_USERNAME" "$DB_DATABASE" \
  > "backups/finance-tracker-$(date +%F-%H%M).dump"

# SQLite (copy the file only while writes are stopped, or use sqlite3 .backup)
sqlite3 database/database.sqlite ".backup 'backups/finance-tracker-$(date +%F-%H%M).sqlite'"
```

### Uploaded files

Receipts live on the `public` storage disk (`storage/app/public`). Back up `storage/app/public` and any other user-uploaded files with the same schedule as the database:

```bash
tar -czf "backups/uploads-$(date +%F-%H%M).tar.gz" storage/app/public
```

Also back up the production `.env` secrets separately in the secret manager. Do not store backups inside the application's public directory.

## 5. Restore procedure

1. Put the application in maintenance mode: `php artisan down --retry=60`.
2. Stop the scheduler and any queue workers.
3. Restore the database into an empty database using the matching engine:

```bash
# MySQL / MariaDB
gunzip < backups/finance-tracker-YYYY-MM-DD-HHMM.sql.gz \
  | mysql -h "$DB_HOST" -u "$DB_USERNAME" -p "$DB_DATABASE"

# PostgreSQL (drop/recreate the target database first only after confirming it is the right one)
pg_restore --clean --if-exists -h "$DB_HOST" -U "$DB_USERNAME" -d "$DB_DATABASE" \
  backups/finance-tracker-YYYY-MM-DD-HHMM.dump

# SQLite
cp backups/finance-tracker-YYYY-MM-DD-HHMM.sqlite database/database.sqlite
```

4. Restore uploaded files:

```bash
tar -xzf backups/uploads-YYYY-MM-DD-HHMM.tar.gz -C .
```

5. Confirm file ownership and permissions for `storage/` and `bootstrap/cache/`.
6. Clear and rebuild caches:

```bash
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

7. Verify sign-in, dashboard totals, recent transactions, forecast, copilot settings, and admin login. Then exit maintenance mode: `php artisan up`.
8. Restart the scheduler and queue workers if used.

If a restore fails, keep the app in maintenance mode and restore the previous backup. Do not edit production financial rows manually to make totals match.

## 6. Logging and privacy

- Set `LOG_LEVEL=warning` in production and ship logs to a restricted channel.
- AI provider failures log only the exception class. API keys and financial context are not written to logs.
- Admin audit logs store redacted metadata. Never paste API keys, tokens, or private financial records into tickets or chat.
- AI settings endpoints reject non-public addresses and redirects, and DNS is resolved before provider calls.

## 7. Polar billing

Billing uses Polar Checkout Sessions, the Polar Customer Portal, and signed webhooks. No SDK package is required.

```dotenv
POLAR_ACCESS_TOKEN=polar_oat_...
POLAR_WEBHOOK_SECRET=whsec_...
POLAR_API_URL=https://api.polar.sh
POLAR_CURRENCY=usd
```

- Create a Polar organization and one product per paid plan. Use `https://sandbox-api.polar.sh` and sandbox tokens while testing.
- In the admin panel, set **Polar product ID** and **price** on each plan from **Subscription plans**. The pricing page and checkout use the admin price. The Polar product price is a fallback.
- Keep `POLAR_CURRENCY` equal to the currency of your Polar products.
- Create a webhook endpoint in Polar at `https://<your-domain>/webhooks/polar` with the **Raw** format. Subscribe to `subscription.created`, `subscription.updated`, `subscription.active`, `subscription.canceled`, `subscription.revoked`, `subscription.past_due`, `subscription.paused`, `subscription.resumed`, `subscription.uncanceled`, `subscription.cycled`, `order.paid`, and `order.refunded`.
- Copy the endpoint secret to `POLAR_WEBHOOK_SECRET`. Local testing can use `polar webhook listen` instead.
- Without `POLAR_ACCESS_TOKEN`, production checkout is disabled. Local and testing environments activate a demo subscription.
- Subscriptions stay in sync from webhooks: active/trialing plans grant access, `past_due`/`unpaid` mark payment issues, and `canceled`/`revoked` remove access at the end of the billing period. A full refund (`order.refunded`) removes access at once. A partial refund keeps access.

## 8. Dependency advisories

Run `composer audit` and `npm audit` during each release review. Record accepted advisories and upgrade direct dependencies in a planned change, then run the full test suite and build before release.
