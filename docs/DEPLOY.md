# Deploy di VPS (Ubuntu + nginx + PHP-FPM + MySQL)

Panduan satu server. Ganti `app.contoh.com.au` dan path sesuai server Anda.

## 1. Paket

```bash
sudo apt install nginx mysql-server supervisor git unzip \
  php8.4-fpm php8.4-cli php8.4-mysql php8.4-mbstring php8.4-xml php8.4-curl php8.4-zip php8.4-gd php8.4-intl php8.4-bcmath
# Composer dan Node.js 22 LTS dipasang terpisah.
```

PHP 8.3 juga didukung. Ekstensi `intl` dan `mbstring` wajib.

## 2. Database

```sql
CREATE DATABASE rusli CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'rusli'@'localhost' IDENTIFIED BY '<kata-sandi-kuat>';
GRANT ALL ON rusli.* TO 'rusli'@'localhost';
```

## 3. Aplikasi

```bash
sudo mkdir -p /var/www/rusli && sudo chown deploy:www-data /var/www/rusli
git clone https://github.com/purcoden/ruslidistribution.git /var/www/rusli && cd /var/www/rusli
cp .env.example .env && php artisan key:generate
# Isi .env: APP_ENV=production, APP_DEBUG=false, APP_URL=https://app.contoh.com.au, DB_*, MAIL_*,
# SESSION_SECURE_COOKIE=true, SEED_ADMIN_EMAIL (+ SEED_ADMIN_PASSWORD atau biarkan acak)
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force --seed        # perusahaan, role, admin awal
chmod -R ug+rwX storage bootstrap/cache
php artisan crm:doctor
```

Kosongkan `SEED_ADMIN_PASSWORD` di `.env` setelah seeding. Admin awal login lalu mengganti kata sandi dari menu **Ganti kata sandi**.

## 4. nginx

```nginx
server {
    listen 443 ssl http2;
    server_name app.contoh.com.au;
    root /var/www/rusli/public;
    index index.php;

    ssl_certificate     /etc/letsencrypt/live/app.contoh.com.au/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/app.contoh.com.au/privkey.pem;

    client_max_body_size 12M;               # foto kunjungan (maks. 8 MB) dan import customer (maks. 5 MB)

    location / { try_files $uri $uri/ /index.php?$query_string; }
    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
    }
    location ~ /\.(?!well-known).* { deny all; }
    location ~* \.(?:js|css|woff2|png|jpg|svg|ico)$ { expires 30d; access_log off; }
}
server { listen 80; server_name app.contoh.com.au; return 301 https://$host$request_uri; }
```

PWA (pasang di layar utama) hanya berfungsi lewat **HTTPS**. Bila nginx berada di belakang load balancer, isi `TRUSTED_PROXIES` di `.env`.

## 5. Antrean dan scheduler (wajib)

Email (misalnya tautan lupa kata sandi) dikirim lewat antrean. Scheduler disiapkan untuk modul berikutnya.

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

Cron untuk user `www-data`:

```
* * * * * cd /var/www/rusli && php artisan schedule:run >> /dev/null 2>&1
30 2 * * * /var/www/rusli/scripts/backup.sh >> /var/log/rusli-backup.log 2>&1
```

Belum ada tugas terjadwal; daftarkan di `routes/console.php` saat modul baru membutuhkannya.

## 6. Email

- SMTP: isi `MAIL_*`, uji `php artisan crm:mail-test alamat@anda.com`. Pasang SPF dan DKIM di DNS domain pengirim agar email tidak masuk spam.

## 7. Pembaruan

```bash
cd /var/www/rusli && ./scripts/deploy.sh
```

## 8. Cadangan dan pemulihan

`scripts/backup.sh` membuat dump database dan arsip berkas privat (`storage/app/private`), menyimpan 14 hari.
**Salin hasilnya ke lokasi lain** (rclone/S3/server kedua) dan uji pemulihan berkala:

```bash
gunzip < db-YYYYMMDD-HHMMSS.sql.gz | mysql -u rusli -p rusli
tar -xzf files-YYYYMMDD-HHMMSS.tar.gz -C /var/www/rusli/storage/app
```

## 9. Pemantauan

- `GET /up` mengembalikan 200 bila aplikasi hidup (untuk uptime monitor).
- `php artisan crm:doctor` memeriksa konfigurasi produksi; jalankan setelah setiap perubahan `.env`.
- Log: `storage/logs/laravel.log`, `/var/log/rusli-worker.log`. Pantau tabel `failed_jobs`.

## 10. Keamanan: ringkasan yang sudah berlaku

HTTPS dipaksa di produksi, cookie sesi aman, header keamanan + Content-Security-Policy, batas percobaan login,
sesi perangkat lain keluar saat kata sandi diganti, akun nonaktif keluar seketika, kata sandi sementara wajib diganti,
role dan izin per perusahaan, Administrator terkunci dan minimal satu per perusahaan.
