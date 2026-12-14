# Deploy di VPS (Ubuntu + nginx + PHP-FPM + MySQL)

Panduan satu server. Ganti `crm.contoh.co.id` dan path sesuai server Anda.

## 1. Paket

```bash
sudo apt install nginx mysql-server supervisor git unzip \
  php8.4-fpm php8.4-cli php8.4-mysql php8.4-mbstring php8.4-xml php8.4-curl php8.4-zip php8.4-gd php8.4-intl php8.4-bcmath
# Composer dan Node.js 22 LTS dipasang terpisah.
```

PHP 8.3 juga didukung. Naikkan batas unggah di `/etc/php/8.4/fpm/php.ini`
(`upload_max_filesize = 12M`, `post_max_size = 14M`) lalu `systemctl reload php8.4-fpm`; bawaan 2 MB akan menolak foto dan dokumen. Ekstensi `gd` (foto kunjungan, PDF), `intl`, `mbstring`, `exif` wajib.

## 2. Database

```sql
CREATE DATABASE crm CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'crm'@'localhost' IDENTIFIED BY '<kata-sandi-kuat>';
GRANT ALL ON crm.* TO 'crm'@'localhost';
```

## 3. Aplikasi

```bash
sudo mkdir -p /var/www/crm && sudo chown deploy:www-data /var/www/crm
git clone https://github.com/purcoden/crm-binagroup.git /var/www/crm && cd /var/www/crm
cp .env.example .env && php artisan key:generate
# Isi .env: APP_ENV=production, APP_DEBUG=false, APP_URL=https://crm.contoh.co.id, DB_*, MAIL_*,
# SESSION_SECURE_COOKIE=true, SEED_ADMIN_EMAIL (+ SEED_ADMIN_PASSWORD atau biarkan acak)
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force --seed        # perusahaan, role, admin awal
php artisan storage:link                  # tidak dipakai foto (privat), aman dilewati
chmod -R ug+rwX storage bootstrap/cache
php artisan crm:doctor
```

Kosongkan `SEED_ADMIN_PASSWORD` di `.env` setelah seeding. Admin awal login lalu mengganti kata sandi dari menu **Ganti kata sandi**.

## 4. nginx

```nginx
server {
    listen 443 ssl http2;
    server_name crm.contoh.co.id;
    root /var/www/crm/public;
    index index.php;

    ssl_certificate     /etc/letsencrypt/live/crm.contoh.co.id/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/crm.contoh.co.id/privkey.pem;

    client_max_body_size 12M;               # foto kunjungan (maks. 8 MB) dan import customer (maks. 5 MB)

    location / { try_files $uri $uri/ /index.php?$query_string; }
    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
    }
    location ~ /\.(?!well-known).* { deny all; }
    location ~* \.(?:js|css|woff2|png|jpg|svg|ico)$ { expires 30d; access_log off; }
}
server { listen 80; server_name crm.contoh.co.id; return 301 https://$host$request_uri; }
```

Kamera dan GPS di ponsel hanya berfungsi lewat **HTTPS**. Bila nginx berada di belakang load balancer, isi `TRUSTED_PROXIES` di `.env`.

## 5. Antrean dan scheduler (wajib)

Email, campaign, pengiriman quotation, dan penjadwalan berjalan lewat keduanya.

`/etc/supervisor/conf.d/crm-worker.conf`:

```ini
[program:crm-worker]
command=php /var/www/crm/artisan queue:work --tries=1 --max-time=3600
user=www-data
autostart=true
autorestart=true
stopwaitsecs=3600
stdout_logfile=/var/log/crm-worker.log
```

Cron untuk user `www-data`:

```
* * * * * cd /var/www/crm && php artisan schedule:run >> /dev/null 2>&1
30 2 * * * /var/www/crm/scripts/backup.sh >> /var/log/crm-backup.log 2>&1
```

Scheduler menjalankan: `campaigns:dispatch` (tiap menit), `quotations:expire` (00.10), `retention:scan` (06.20), `documents:expiring` (06.40), `notifications:prune` (mingguan). Email lupa kata sandi juga lewat antrean.

## 6. Email dan WhatsApp

- SMTP: isi `MAIL_*`, uji `php artisan crm:mail-test alamat@anda.com`. Pasang SPF dan DKIM di DNS domain pengirim agar email blast tidak masuk spam.
- WhatsApp: lihat bagian "Campaign dan WhatsApp" di README (token, app secret, webhook `https://crm.contoh.co.id/webhooks/whatsapp`).

## 7. Pembaruan

```bash
cd /var/www/crm && ./scripts/deploy.sh
```

## 8. Cadangan dan pemulihan

`scripts/backup.sh` membuat dump database dan arsip foto kunjungan (`storage/app/private`), menyimpan 14 hari.
**Salin hasilnya ke lokasi lain** (rclone/S3/server kedua) dan uji pemulihan berkala:

```bash
gunzip < db-YYYYMMDD-HHMMSS.sql.gz | mysql -u crm -p crm
tar -xzf files-YYYYMMDD-HHMMSS.tar.gz -C /var/www/crm/storage/app
```

## 9. Pemantauan

- `GET /up` mengembalikan 200 bila aplikasi hidup (untuk uptime monitor).
- `php artisan crm:doctor` memeriksa konfigurasi produksi; jalankan setelah setiap perubahan `.env`.
- Log: `storage/logs/laravel.log`, `/var/log/crm-worker.log`. Pantau tabel `failed_jobs`.

## 10. Keamanan: ringkasan yang sudah berlaku

HTTPS dipaksa di produksi, cookie sesi aman, header keamanan + Content-Security-Policy, batas percobaan login,
sesi perangkat lain keluar saat kata sandi diganti, akun nonaktif keluar seketika, kata sandi sementara wajib diganti,
isolasi data per perusahaan (gagal tertutup), audit log yang tidak bisa diubah, webhook WhatsApp bertanda tangan HMAC,
ekspor Excel (.xlsx) bebas injeksi rumus.
