# Rusli Distributions

Sistem internal **Rusli Distributions Pty Ltd** (Imports / Exports) untuk tiga unit usaha:
ANA Shop, ANA Food, dan ANA Furniture.

Stack: Laravel 13, Blade, Alpine.js, Tailwind CSS 4, MySQL. PHP 8.3 atau 8.4.

## Isi saat ini

- Login, lupa kata sandi, kata sandi sementara wajib diganti, batas percobaan login.
- Perusahaan: profil (nama, badan hukum) dan pemilih perusahaan aktif. Tidak ada cabang.
- Pengguna: tambah ke satu atau beberapa perusahaan, ubah role, nonaktifkan, reset kata sandi.
- Role & izin per perusahaan: role **Administrator** bawaan (terkunci, semua izin) dan role kustom
  dengan matriks izin, plus izin tambahan per pengguna.
- Dashboard, PWA (bisa dipasang di layar utama), header keamanan dan Content-Security-Policy.

Identitas grup (nama, tagline, logo) ada di `config/group.php`. Modul dan izin ada di `config/rbac.php`;
modul baru cukup ditambahkan ke `modules`, lalu jalankan `php artisan db:seed --class=RolePermissionSeeder`.

## Menjalankan di lokal (Laragon)

1. Salin `.env.example` ke `.env`, isi `DB_*`, lalu isi akun administrator awal:
   `SEED_ADMIN_EMAIL` dan `SEED_ADMIN_PASSWORD`. Kata sandi jangan di-commit.
2. Pasang dependensi dan buat database dari nol:

   ```bash
   composer install
   npm install
   npm run build
   php artisan key:generate
   php artisan migrate:fresh --seed
   ```

3. Buka `APP_URL`, masuk dengan akun administrator. Kosongkan lagi `SEED_ADMIN_PASSWORD` setelah seeding.

## Pengujian

```bash
php artisan test
```

Pengujian memakai SQLite di memori (lihat `phpunit.xml`).

## Deploy

Lihat `docs/DEPLOY.md`.
