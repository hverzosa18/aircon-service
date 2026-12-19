# Going live

This guide puts the app on a Linux server (a VPS, Laravel Forge, Ploi, or similar) with SQLite. When you're done, `php artisan app:check` should pass and the admin dashboard's "Before going live" box disappears.

## 1. What you need

- A server with PHP 8.3+ (extensions: `pdo_sqlite`, `sqlite3`, `zip`, `mbstring`, `intl`, `gd`), Composer, Node 20+, Nginx or Caddy, and HTTPS (Let's Encrypt).
- A domain, for example `book.yourshop.ph`.
- A [Semaphore](https://semaphore.co) account with credits and an approved sender name.
- For online deposits: a verified [PayMongo](https://dashboard.paymongo.com) account. Skip this if deposits stay at 0%.

SQLite is fine for one shop. If you'd rather use MySQL or PostgreSQL, set `DB_CONNECTION` and the `DB_*` settings, and back the database up with your host's tools, because `app:backup` only copies SQLite databases.

## 2. Install

```bash
git clone <your repo> /var/www/aircon && cd /var/www/aircon
composer install --no-dev --optimize-autoloader
npm ci && npm run build
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
```

Edit `.env`:

```dotenv
APP_NAME="Your Shop Name"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://book.yourshop.ph

LOG_LEVEL=warning
SESSION_SECURE_COOKIE=true
QUEUE_CONNECTION=database

SMS_DRIVER=semaphore
SEMAPHORE_API_KEY=...
SMS_SENDER_NAME=YOURSHOP

# Only if you take online deposits:
PAYMENTS_DRIVER=paymongo
PAYMONGO_SECRET_KEY=sk_live_...
PAYMONGO_WEBHOOK_SECRET=whsk_...

# Optional: copy each nightly backup off the server (configure the disk in config/filesystems.php).
# BACKUP_DISK=s3
```

Then:

```bash
php artisan migrate --force
php artisan db:seed --force        # sample services, unit types and prices to edit. No logins are created in production.
php artisan storage:link
php artisan app:create-admin       # your own admin login (asks for a password)
php artisan optimize
```

Point the web server's document root at `public/`. The web server user must be able to write to `storage/`, `bootstrap/cache/` and `database/` (SQLite needs the folder, not just the file).

## 3. Background work

Two things must run all the time. Without them no SMS goes out and no reminders or backups happen.

**Cron** (runs reminders at 9am, backups at 2am, and a health heartbeat):

```cron
* * * * * cd /var/www/aircon && php artisan schedule:run >> /dev/null 2>&1
```

**Queue worker** (sends SMS and retries failures 3 more times over about 12 minutes). With Supervisor:

```ini
[program:aircon-queue]
command=php /var/www/aircon/artisan queue:work --sleep=3 --tries=4 --max-time=3600
directory=/var/www/aircon
user=www-data
autostart=true
autorestart=true
stopwaitsecs=60
redirect_stderr=true
stdout_logfile=/var/www/aircon/storage/logs/queue.log
```

Forge and Ploi have "Scheduler" and "Queue worker" screens that do the same.

## 4. In the admin panel

1. Sign in at `https://book.yourshop.ph/admin` with the account from `app:create-admin`.
2. **Settings > Shop settings**: name, phone, Messenger link, hours, service area, closed days, deposit percent.
3. **Pricing**: replace the sample prices, add-ons, travel zones and the sample `COOL100` promo.
4. **Technicians**: add your technicians and give each one a login for the phone app at `/tech`.
5. Send yourself a test inquiry from the public site, quote it, book it, and check the SMS arrives. **Settings > SMS log** shows every message and lets you resend failed ones.

## 5. PayMongo (only for deposits)

1. In the PayMongo dashboard, create a webhook for `https://book.yourshop.ph/webhooks/paymongo` with the event `checkout_session.payment.paid`, and copy its secret into `PAYMONGO_WEBHOOK_SECRET`.
2. Try the full flow with test keys (`sk_test_...`) first: book with a deposit, pay with the test GCash page, then cancel the job and refund it. Then switch to live keys and run `php artisan optimize` again.

## 6. Check it

```bash
php artisan app:check
```

Every line should say OK, except possibly "Backup in the last day" on the first day. The heartbeat checks need the cron and the worker to have run for about five minutes.

## Updating

```bash
php artisan down
git pull
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan optimize
php artisan queue:restart
php artisan up
```

## Backups and restore

`php artisan app:backup` runs nightly and keeps the newest 14 zips in `storage/app/backups` (`BACKUP_KEEP` to change). Each zip holds `database.sqlite`, the customer signatures, and the uploaded photos. A backup on the same server won't survive losing the server, so set `BACKUP_DISK`, or download the zips regularly.

To restore: `php artisan down`, copy `database.sqlite` from the zip over `database/database.sqlite`, put `signatures/` back in `storage/app/private/signatures` and `public/` in `storage/app/public`, then `php artisan up`.

## Behind Cloudflare or a load balancer

If HTTPS ends at a proxy, Laravel has to trust it, or it builds `http://` links and the HTTPS check fails. Add `$middleware->trustProxies(at: '*');` in `bootstrap/app.php` only when the server can't be reached except through that proxy.

## Security notes

- No demo logins are created in production. If you seeded locally and copied that database up, `app:check` lists the demo accounts to remove.
- Customer signatures are stored privately and only shown on receipts. Uploaded job and inquiry photos are public files with random names.
- Staff can't see portal sign-in codes in the SMS log.
- Every response sends `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy` and `Permissions-Policy`, plus HSTS over HTTPS. There's no Content-Security-Policy yet, because Livewire and Alpine need extra setup for one.
