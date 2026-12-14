# Deploying to a VPS (Ubuntu + nginx + PHP-FPM + MySQL)

Single-server guide. Replace `app.example.com.au` and the paths to suit your server.

## 1. Packages

```bash
sudo apt install nginx mysql-server supervisor git unzip \
  php8.4-fpm php8.4-cli php8.4-mysql php8.4-mbstring php8.4-xml php8.4-curl php8.4-zip php8.4-gd php8.4-intl php8.4-bcmath
# Install Composer and Node.js 22 LTS separately.
```

PHP 8.3 is also supported. The `intl` and `mbstring` extensions are required.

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
# Fill in .env: APP_ENV=production, APP_DEBUG=false, APP_URL=https://app.example.com.au, DB_*, MAIL_*,
# SESSION_SECURE_COOKIE=true, SEED_ADMIN_EMAIL (+ SEED_ADMIN_PASSWORD, or leave it empty for a random one)
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force --seed        # companies, roles, initial admin
chmod -R ug+rwX storage bootstrap/cache
php artisan crm:doctor
```

Clear `SEED_ADMIN_PASSWORD` in `.env` after seeding. The initial admin signs in and changes the password via **Change password**.

## 4. nginx

```nginx
server {
    listen 443 ssl http2;
    server_name app.example.com.au;
    root /var/www/rusli/public;
    index index.php;

    ssl_certificate     /etc/letsencrypt/live/app.example.com.au/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/app.example.com.au/privkey.pem;

    client_max_body_size 12M;

    location / { try_files $uri $uri/ /index.php?$query_string; }
    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
    }
    location ~ /\.(?!well-known).* { deny all; }
    location ~* \.(?:js|css|woff2|png|jpg|svg|ico)$ { expires 30d; access_log off; }
}
server { listen 80; server_name app.example.com.au; return 301 https://$host$request_uri; }
```

The PWA (install to home screen) only works over **HTTPS**. If nginx sits behind a load balancer, set `TRUSTED_PROXIES` in `.env`.

## 5. Queue and scheduler (required)

Emails (such as password reset links) are sent through the queue. The scheduler prunes old activity log entries and read notifications every night (`ACTIVITY_RETENTION_DAYS`, `NOTIFICATION_RETENTION_DAYS`).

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

## 6. Email

- SMTP: fill in `MAIL_*` and test with `php artisan crm:mail-test you@example.com`. Add SPF and DKIM records to the sending domain's DNS so mail doesn't land in spam.

## 7. Updates

```bash
cd /var/www/rusli && ./scripts/deploy.sh
```

## 8. Backup and restore

`scripts/backup.sh` creates a database dump and an archive of private files (`storage/app/private`), kept for 14 days.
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

HTTPS enforced in production, secure session cookies, security headers + Content-Security-Policy, sign-in rate limiting,
other devices signed out when a password changes, deactivated accounts signed out immediately, temporary passwords must be changed,
per-company roles and permissions, and a locked Administrator role with at least one per company.
