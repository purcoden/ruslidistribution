# Deploying to a VPS (Ubuntu + nginx + PHP-FPM + MySQL)

Single-server guide. Replace `example.com.au` and the paths to suit your server.

## 1. Packages

```bash
sudo apt install nginx mysql-server supervisor git unzip \
  php8.4-fpm php8.4-cli php8.4-mysql php8.4-mbstring php8.4-xml php8.4-curl php8.4-zip php8.4-gd php8.4-intl php8.4-bcmath
# Install Composer and Node.js 22 LTS separately.
```

PHP 8.3 is also supported. The `intl` and `mbstring` extensions are required.

Product photos: the browser shrinks phone photos before upload, but allow some room. In
`/etc/php/8.4/fpm/php.ini` set `upload_max_filesize = 10M`, `post_max_size = 40M` and `max_file_uploads = 20`,
then `sudo systemctl reload php8.4-fpm`.

## 2. Database

```sql
CREATE DATABASE rusli CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'rusli'@'localhost' IDENTIFIED BY '<strong-password>';
GRANT ALL ON rusli.* TO 'rusli'@'localhost';
```

## 3. Application

```bash
sudo mkdir -p /var/www/rusli && sudo chown deploy:www-data /var/www/rusli
git clone https://github.com/purcoden/ruslidistribution.git /var/www/rusli && cd /var/www/rusli
cp .env.example .env && php artisan key:generate
# Fill in .env: APP_ENV=production, APP_DEBUG=false, APP_URL=https://example.com.au, DB_*, MAIL_*,
# SESSION_SECURE_COOKIE=true, SEED_ADMIN_EMAIL (+ SEED_ADMIN_PASSWORD, or leave it empty for a random one)
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force --seed        # companies, roles, initial admin
php artisan storage:link                  # product photos are served from public/storage
chmod -R ug+rwX storage bootstrap/cache
php artisan crm:doctor
```

The migrations also create the three stock locations (Shared warehouse, ANA Shop store, ANA Furniture showroom);
rename them or add bins under **Settings → Locations**.

Barcode scanning with the phone camera only works over **https** (browsers block the camera on plain http, except
on `localhost`). The `Permissions-Policy` header allows the camera for this site only.

Purchase orders are emailed to suppliers with the `MAIL_*` settings in `.env`. Without them, use "Mark as sent"
and send the PDF yourself.

Clear `SEED_ADMIN_PASSWORD` in `.env` after seeding. The initial admin signs in and changes the password via **Change password**.

## 4. nginx

```nginx
server {
    listen 443 ssl http2;
    server_name example.com.au;
    root /var/www/rusli/public;
    index index.php;

    ssl_certificate     /etc/letsencrypt/live/example.com.au/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/example.com.au/privkey.pem;

    client_max_body_size 40M;

    location / { try_files $uri $uri/ /index.php?$query_string; }
    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
    }
    location ~ /\.(?!well-known).* { deny all; }
    location ~* \.(?:js|css|woff2|png|jpg|svg|ico)$ { expires 30d; access_log off; }
}
server { listen 80; server_name example.com.au; return 301 https://$host$request_uri; }
```

One domain serves everything: the public site at `/` and the staff back office at `/admin-panel`.
The staff PWA (install to home screen, scope `/admin-panel/`) only works over **HTTPS**. If nginx sits behind a load balancer, set `TRUSTED_PROXIES` in `.env`.

## 5. Queue and scheduler (required)

Emails (such as password reset links) are sent through the queue. The scheduler prunes old activity log entries and read notifications every night (`ACTIVITY_RETENTION_DAYS`, `NOTIFICATION_RETENTION_DAYS`), deletes unconfirmed import uploads after a day, sends the daily low-stock and weekly expiry summaries, and emails stock warnings, payment reminders and new products. It also works off the queue every minute, so without a queue worker emails still leave within about a minute. Times use `APP_TIMEZONE` (default Australia/Sydney). Imports need the PHP `zip` and `xmlreader` extensions.

`/etc/supervisor/conf.d/rusli-worker.conf`:

```ini
[program:rusli-worker]
command=php /var/www/rusli/artisan queue:work --tries=1 --max-time=3600
user=www-data
autostart=true
autorestart=true
stopwaitsecs=3600
stdout_logfile=/var/log/rusli-worker.log
```

Cron for the `www-data` user:

```
* * * * * cd /var/www/rusli && php artisan schedule:run >> /dev/null 2>&1
30 2 * * * /var/www/rusli/scripts/backup.sh >> /var/log/rusli-backup.log 2>&1
```

Scheduled tasks live in `routes/console.php`.

Card and PayPal payments (`payments:sync`, every minute) depend on the scheduler too: without it, a customer who closes the tab after paying leaves an order that looks unpaid. The server must reach `connect.squareup.com` and `api-m.paypal.com` over HTTPS. Keep `APP_KEY` when you move the site, or the saved payment keys have to be entered again.

## 6. Email

- SMTP: fill in `MAIL_*` and test with `php artisan crm:mail-test you@example.com`. Add SPF and DKIM records to the sending domain's DNS so mail doesn't land in spam.

## 7. Updates

```bash
cd /var/www/rusli && ./scripts/deploy.sh
```

## 8. Backup and restore

`scripts/backup.sh` creates a database dump and an archive of private files and product photos (`storage/app/private`, `storage/app/public`), kept for 14 days.
**Copy the output somewhere else** (rclone/S3/a second server) and test restores regularly:

```bash
gunzip < db-YYYYMMDD-HHMMSS.sql.gz | mysql -u rusli -p rusli
tar -xzf files-YYYYMMDD-HHMMSS.tar.gz -C /var/www/rusli/storage/app
```

## 9. Monitoring

- `GET /up` returns 200 when the app is up (for uptime monitors).
- `php artisan crm:doctor` checks the production configuration; run it after every `.env` change.
- Logs: `storage/logs/laravel.log`, `/var/log/rusli-worker.log`. Keep an eye on the `failed_jobs` table.

## 10. Security: what's already in place

HTTPS enforced in production, secure and encrypted session cookies, security headers + Content-Security-Policy,
`Cache-Control: no-store` on signed-in pages, other devices signed out when a password changes, deactivated accounts
signed out immediately, temporary passwords must be changed, per-company roles and permissions, and a locked
Administrator role with at least one per company.

Sign-in:

- Failed attempts are limited three ways: email + IP (5 a minute), per account (`LOGIN_MAX_ATTEMPTS_PER_ACCOUNT`
  in 15 minutes, from any address) and per IP (`LOGIN_MAX_ATTEMPTS_PER_IP` in 10 minutes, across accounts), plus
  20 requests a minute per IP on the sign-in form. Every lockout is logged and the account owner and administrators
  are notified. Trade-off: someone who knows an email can keep that account locked for 15 minutes at a time;
  the owner can still reset their password by email.
- Unknown emails, deactivated accounts and wrong passwords get the same message and take the same time.
- Two-factor authentication (TOTP, RFC 6238). Secrets and recovery codes are encrypted with `APP_KEY`; each code
  works once. Five wrong codes cancel the sign-in. **Turn it on for every administrator** (`crm:doctor` warns
  until they have).
- A sign-in ends after `SESSION_MAX_HOURS` (default 12) even while in use, and after `SESSION_LIFETIME` minutes idle.

Changing `APP_KEY` makes stored two-factor secrets unreadable: users would need an administrator to reset their
two-factor. Keep `APP_KEY` in your password manager.
