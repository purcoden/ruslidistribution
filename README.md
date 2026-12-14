# ERP BINAGROUP

CRM untuk forwarding dan logistik, satu sistem untuk tiga perusahaan:
PT Bina Global Transport (BGT), PT Binex Logistic (BNX), dan PT Total Trans Logistik (TTL).

Stack: Laravel 13, Blade, Alpine.js, Tailwind CSS 4, MySQL. Target runtime PHP 8.4
(kode juga berjalan di PHP 8.3).

## Status

- **Fase 0 (fondasi):** login, perusahaan dan cabang, role dan izin per perusahaan, audit log,
  pemilih perusahaan.
- **Fase 1:** customer dan PIC, import Excel/CSV dengan deteksi duplikat, opportunity dan Kanban
  pipeline, Inbox Lead dengan saran penugasan, task, dan timeline interaksi.

- **Fase 2:** kunjungan lapangan dengan check-in GPS + foto kamera, laporan wajib saat check-out,
  persetujuan jadwal, review temuan anti-curang, dan PWA (bisa dipasang di layar utama).

- **Fase 3:** rate inquiry (sales minta harga, pricing menjawab), quotation fleksibel dengan item bebas,
  diskon, PPN, margin otomatis, approval margin rendah, PDF berkop per perusahaan, dan alur
  terkirim/diterima/ditolak yang menggerakkan pipeline.

- **Fase 4:** campaign email dan WhatsApp (API resmi Meta) dengan audiens dari filter, variasi subjek,
  jadwal kirim otomatis, kuota harian per sales, approval, pelacakan terkirim/dibaca/dibalas,
  berhenti berlangganan, WhatsApp Inbox, dan kelola nomor WhatsApp per sales.

- **Fase 5:** dashboard per periode (omzet vs target, win rate, funnel, tren, sumber lead, papan sales),
  Target & KPI bulanan per sales, analisis Win/Loss, Customer Retention (plus task otomatis), laporan CSV.
- **Fase 6:** kelola pengguna dan role per perusahaan, matriks izin, audit log viewer, Content-Security-Policy,
  kata sandi sementara wajib diganti, uji MySQL/MariaDB, `crm:doctor`, panduan deploy, cadangan, dan CI.

- **Tambahan:** notifikasi dalam aplikasi (lonceng), dokumen customer, dan lupa kata sandi lewat email.

- **Rekrutmen (HRD):** lowongan, halaman karier publik per perusahaan (`/karier/{kode}`), pertanyaan penyaring dengan syarat wajib,
  skor kecocokan berbasis aturan, impor CV/CSV (Jobstreet), pipeline pelamar, aksi massal, Paket Rekomendasi PDF untuk ditandatangani
  management, pencatatan keputusan management oleh HRD, dan masa simpan data kandidat yang bisa diatur (`php artisan recruitment:purge`).
  Direksi/owner tidak memakai aplikasi: keputusan mereka manual dan dicatat HRD. Role Direksi tidak lagi ditawarkan saat menambah karyawan.

## Cakupan data per role

| Role | Melihat | Mengubah |
|---|---|---|
| Admin Group, Direksi | seluruh perusahaan | Admin Group: semua. Direksi: tidak ada |
| Manager, Supervisor | seluruh perusahaan | data cabangnya sendiri |
| Sales | data miliknya | data miliknya |

## Pipeline

Perpindahan tahap hanya lewat `TransitionOpportunity`: lead tanpa sales tidak bisa keluar dari
New Lead, Closed Lost wajib alasan, Field Visit Scheduled wajib tanggal, Closed Won wajib nilai
dan mengaktifkan customer, Quotation Sent membuat task follow-up otomatis. Tahap yang nanti hanya
boleh diisi modul lain (misalnya Quotation Sent oleh modul Quotation) dikunci lewat
`crm.pipeline.system_driven_stages`.

## Kunjungan lapangan

Alur: sales menjadwalkan → supervisor/manager cabang menyetujui (jadwal supervisor ke atas
langsung disetujui) → di hari-H sales check-in di lokasi → check-out dengan laporan.

- **Radius.** Server menghitung jarak (Haversine) ke titik customer; di luar `crm.visits.radius_m`
  (default 150 m, `VISIT_RADIUS_M`) check-in ditolak. Percobaan yang ditolak tetap tercatat di
  `gps_logs` (tidak bisa diubah/dihapus).
- **Foto.** Hanya dari kamera langsung (`getUserMedia`, tanpa unggah galeri). Server memvalidasi,
  menggambar ulang (membuang EXIF), mengecilkan, dan menempelkan cap waktu server + koordinat.
  Disimpan di disk privat, dilayani lewat rute berotorisasi.
- **Temuan** (tidak memblokir, tetapi masuk antrean review): akurasi GPS rendah, jam perangkat
  berbeda dari server, foto ber-EXIF lama, perpindahan antar check-in tidak masuk akal, durasi
  terlalu singkat, check-out di luar radius. Ambang ada di `config/crm.php`.
- **Selesai kunjungan** otomatis mencatat interaksi, membuat task follow-up, dan task quotation
  bila customer memintanya. Menjadwalkan dengan opportunity memajukan lead ke Field Visit Scheduled.
- **Titik lokasi customer** hanya diubah lewat pengajuan koreksi (disetujui supervisor/manager/admin);
  sales tidak bisa mengedit koordinat langsung.
- **Batasan.** Browser tidak bisa mendeteksi aplikasi fake GPS secara andal, jadi pertahanannya
  berlapis (radius di server, foto kamera, pola kejanggalan, review manusia). Check-in/out butuh
  internet dan tidak diantrekan offline. Foto memakai font DejaVu/Liberation bila ada di server
  (`crm.visits.watermark_fonts`), jika tidak jatuh ke font bawaan GD. Kamera dan GPS butuh HTTPS.

## Quotation

Alur: draft → diajukan → (approval Manager bila margin di bawah `companies.min_margin_pct`,
selain itu otomatis disetujui) → ditandai terkirim → diterima/ditolak customer.

- Angka (subtotal, pajak, total, biaya, margin) selalu dihitung server dari item; input dari
  browser hanya pratinjau. Rupiah bulat, pembulatan per baris, PPN dari nilai setelah diskon.
- Nomor `QT/{KODE}/{TAHUN}/{BULAN}/{urut}`, berurutan per perusahaan per bulan.
- Biaya internal dan margin tidak pernah tampil di PDF. PDF baru bisa diunduh setelah disetujui.
- Approver bukan pembuatnya sendiri, dan harus punya `quotations.approve` di cabang yang sama.
- Terkirim memajukan opportunity ke Quotation Sent (dan membuat task follow-up); diterima menutup
  opportunity sebagai Won senilai quotation. `php artisan quotations:expire` (terjadwal harian)
  menandai yang lewat masa berlaku. 
- **Mata uang:** IDR, USD, SGD, EUR, CNY. Jumlah disimpan dalam satuan terkecil (Rupiah utuh, sen untuk
  lainnya) bersama kurs ke Rupiah; deal yang diterima dicatat ke pipeline dalam Rupiah.
- **Template** disimpan per perusahaan (tanpa biaya internal). **Revisi** bernomor `{nomor}-R{n}`; versi lama
  menjadi Digantikan revisi saat revisinya terkirim.
- **Email + PDF:** dari halaman quotation yang sudah disetujui; masuk antrean, dicatat sebagai interaksi.

## Campaign dan WhatsApp

- **Audiens** = PIC aktif dari customer yang boleh dilihat pemilik campaign (sales: miliknya), difilter
  tier/status/industri/kota/cabang, tanpa duplikat dan tanpa yang berhenti berlangganan. Daftar penerima
  dibekukan saat campaign dijadwalkan.
- **Alur:** draft → jadwalkan (tanggal + jam) → bila dibuat sales, menunggu approval supervisor/manager →
  terkirim otomatis oleh scheduler. Bisa dijeda, dilanjutkan, dibatalkan; yang gagal bisa dikirim ulang.
- **Batas kirim:** `crm.campaign.daily_cap` per sales per kanal per hari (email 500, WhatsApp 100), dilepas
  `batch_per_minute` per menit, hanya di jendela `send_window` (07.00–20.00). Sisa dilanjutkan keesokan hari.
  Ubah angka di `config/crm.php` bila perlu lebih banyak; untuk WhatsApp patuhi juga batas tier nomor dari Meta.
- **Email:** isi pakai Markdown ringan (HTML mentah dibuang), variabel `{{nama}} {{perusahaan}} {{sales}} {{company}}`,
  sampai 5 variasi subjek (penerima dibagi rata), tautan berhenti berlangganan + header One-Click, piksel buka.
  Angka "dibuka" adalah batas bawah (klien yang memblokir gambar tidak terhitung); balasan email ditandai manual.
- **WhatsApp:** hanya pesan template yang disetujui Meta. Status sent/delivered/read/failed dan balasan masuk
  lewat webhook (`/webhooks/whatsapp`, wajib tanda tangan HMAC; tanpa `WHATSAPP_APP_SECRET` semua ditolak).
  Balasan "STOP" otomatis memasukkan nomor ke daftar suppression. Token ada di `.env`, bukan di database.
  `WHATSAPP_DRIVER=log` (bawaan) hanya mencatat pesan; ganti ke `cloud` untuk mengirim sungguhan.
- **Batasan:** balasan WhatsApp belum bisa dijawab dari CRM (hanya dilihat dan ditandai selesai); bounce email
  belum diproses otomatis.

## Target, dashboard, dan laporan

- **Pencapaian dihitung dari data**, bukan diisi: omzet = opportunity Won pada bulan penutupan, customer baru,
  kunjungan selesai (yang tidak ditolak review), quotation terkirim. Target diisi per sales per bulan oleh
  Admin Group/Manager (Manager hanya untuk sales di cabangnya); sales hanya melihat angkanya sendiri.
- **Cakupan data** mengikuti role di semua angka dan laporan (sales: miliknya; manager/supervisor/direksi/admin:
  seluruh perusahaan aktif). Tidak pernah lintas perusahaan.
- **Laporan CSV**: pipeline, aktivitas per sales, performa sumber lead. Sel yang diawali `= + - @` diberi apostrof
  (anti CSV injection).
- **Retensi**: kontrak berakhir ≤ 60 hari dan tidak order > 90 hari (`config/crm.php`); `retention:scan` membuat
  task follow-up harian tanpa duplikat.

## Pengguna, role, dan keamanan

- **Pengguna** (menu Pengguna & Role): Admin Group menambah akun, mengubah role/cabang, menonaktifkan akun per
  perusahaan, dan mereset kata sandi. Kata sandi sementara tampil sekali dan wajib diganti saat masuk pertama;
  reset mengeluarkan semua sesi pengguna itu. Email yang sudah punya akun di perusahaan lain cukup ditambahkan.
  Perusahaan selalu punya minimal satu Admin Group aktif, dan akun sendiri tidak bisa dinonaktifkan/diturunkan.
- **Matriks role**: izin per role untuk perusahaan aktif (Admin Group terkunci). Perubahan berlaku seketika dan
  tercatat di audit log. Cakupan data (milik sendiri / cabang / semua) tetap ditentukan oleh role.
- **Audit log**: filter pengguna/aksi/objek/tanggal dan ekspor CSV; tidak bisa diubah atau dihapus.
- **Header keamanan**: Content-Security-Policy aktif otomatis di produksi (`CSP_ENABLED`). Tidak ada skrip atau
  handler inline; `'unsafe-eval'` dibutuhkan Alpine.js.
- `php artisan crm:doctor` memeriksa kesiapan produksi. Panduan lengkap: [docs/DEPLOY.md](docs/DEPLOY.md).

## Notifikasi, dokumen, dan lupa kata sandi

- **Notifikasi dalam aplikasi** (ikon lonceng, disegarkan tiap menit): lead ditugaskan, task dari atasan, jadwal kunjungan
  dan hasil keputusannya, kunjungan yang perlu direview, quotation/campaign menunggu approval dan keputusannya,
  pengajuan lokasi customer, permintaan dan jawaban harga, balasan WhatsApp, campaign selesai, dokumen segera kedaluwarsa.
  Penerima persetujuan dipilih dari izin `*.approve`, level non-Own, dan cabang yang sama. Notifikasi hanya tampil di
  perusahaan terkait, tautannya hanya ke jalur internal, dan yang sudah dibaca >60 hari dibuang (`notifications:prune`).
  Kegagalan membuat notifikasi tidak pernah menggagalkan proses bisnisnya.
- **Dokumen customer** (NPWP, NIB, kontrak, KYC, …): PDF/JPG/PNG/DOCX/XLSX maks. 10 MB. Isi berkas harus cocok dengan
  ekstensinya, nama di disk acak dan privat, diunduh lewat rute berotorisasi dengan `nosniff` + CSP `sandbox`. Pratinjau
  langsung hanya untuk PDF/gambar. Hapus (soft delete) butuh `documents.delete`. `documents:expiring` memberi tahu
  pemilik customer 30 hari sebelum kedaluwarsa. **Pindai antivirus belum ada**; pasang ClamAV di server bila berkas
  datang dari pihak luar yang tidak dipercaya.
- **Lupa kata sandi**: tautan lewat email (berlaku 60 menit, sekali pakai, dibatasi 5/menit). Tanggapan selalu sama
  sehingga alamat terdaftar tidak bisa ditebak; hanya akun aktif dengan akses perusahaan yang dikirimi. Reset
  mengeluarkan semua sesi lama dan membatalkan kewajiban ganti kata sandi sementara.

## Import customer

Template kolom: `nama, jenis, npwp, industri, kota, alamat, tier, pic_nama, pic_jabatan,
pic_telepon, pic_whatsapp, pic_email`. Maksimal 2.000 baris dan 5 MB. Baris yang mirip customer
yang ada (NPWP, telepon, email, atau nama) tidak dibuat otomatis; Manager atau Admin memutuskan
gabung, simpan keduanya, atau lewati. Import berjalan sinkron; pindahkan ke antrean bila file
yang diimpor nanti jauh lebih besar.

## Menjalankan

Kebutuhan: PHP 8.3 atau lebih baru dengan ekstensi `pdo_mysql`, `mbstring`, `intl`, `gd`;
Composer; Node 22; MySQL 8.

```bash
composer install
cp .env.example .env
php artisan key:generate
# isi DB_* dan SEED_ADMIN_EMAIL di .env, lalu:
php artisan migrate --seed
npm install && npm run build
php artisan serve
```

`php artisan migrate --seed` membuat tiga perusahaan, cabangnya, role bawaan, dan satu akun
Admin Group bila `SEED_ADMIN_EMAIL` diisi. Bila `SEED_ADMIN_PASSWORD` kosong, kata sandi acak
ditampilkan satu kali di terminal.

Pengembangan frontend: `npm run dev`.

## Pengujian

```bash
php artisan test
```

Tes memakai SQLite di memori (lihat `phpunit.xml`), jadi tidak butuh MySQL. Seluruh tes juga lulus di
MySQL/MariaDB (CI menjalankan MySQL 8):

```bash
DB_CONNECTION=mysql DB_DATABASE=crm_test DB_USERNAME=root DB_PASSWORD=secret php artisan test
```
 Tes isolasi data
antar perusahaan wajib ada untuk setiap model baru.

## Aturan inti

- **Isolasi perusahaan.** Model yang memakai trait `BelongsToCompany` disaring otomatis ke
  perusahaan aktif. Tanpa perusahaan aktif, kueri mengembalikan nol baris dan penulisan ditolak.
  Di luar request (seeder, artisan) gunakan `CompanyContext::using($company, fn)` atau
  `CompanyContext::unscoped(fn)`.
- **Satu pengguna, banyak perusahaan.** Keanggotaan ada di `company_users`; role disimpan
  per perusahaan (spatie/laravel-permission dengan fitur teams, `team_foreign_key = company_id`).
- **Izin** bernama `{modul}.{aksi}`. Matriks bawaan ada di `config/rbac.php`. Seeding ulang tidak
  menimpa role yang sudah diubah.
- **Audit log** tidak bisa diubah atau dihapus. Pasang trait `Auditable` pada model sensitif.
- **Tanpa pendaftaran mandiri.** Akun dibuat oleh Admin Group.

## Struktur

```
app/Modules/{Account,Audit,Organization,Customers,Pipeline,Tasks,Visits}   fitur per modul: Models, Http, dst.
app/Support                                CompanyContext, scope, trait, enum
config/rbac.php                            matriks izin bawaan
database/seeders                           perusahaan, role, admin awal
tests/Feature/{Tenancy,Account,...}
```

## Produksi

**Email (SMTP).** Isi `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` di `.env`
(alamat pengirim harus diizinkan akun SMTP; satu domain dengan SPF/DKIM agar tidak masuk spam), lalu uji:

```bash
php artisan crm:mail-test alamat@anda.com
```

**Antrean dan scheduler wajib berjalan** (email, campaign, dan lampiran quotation dikirim lewat antrean):

```bash
# cron
* * * * * cd /var/www/crm && php artisan schedule:run >> /dev/null 2>&1
# supervisor / systemd: satu worker
php artisan queue:work --tries=1 --max-time=3600
```

**WhatsApp Cloud API.** Buat WhatsApp Business Account di Meta, isi `WHATSAPP_TOKEN` (system user token),
`WHATSAPP_APP_SECRET`, `WHATSAPP_VERIFY_TOKEN`, set `WHATSAPP_DRIVER=cloud`, daftarkan webhook
`https://domain-anda/webhooks/whatsapp` (field `messages`) dengan verify token yang sama, lalu tambahkan
nomor di menu Nomor WhatsApp (Admin Group) dengan Phone Number ID dari Meta.


- `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, HTTPS wajib.
- `php artisan config:cache route:cache view:cache` setelah deploy.
- Header keamanan dasar dipasang `SecurityHeaders`. Content-Security-Policy menyusul setelah
  aset produksi final.
- Email lewat SMTP (isi `MAIL_*`). Antrean memakai driver database sampai Fase 4, lalu Redis.
