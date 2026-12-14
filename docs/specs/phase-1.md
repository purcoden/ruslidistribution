# Fase 1: Data master, WMS sederhana, pembelian

Status: **draf untuk review (revisi 2)**. Keputusan umum dan standar UI ada di [README.md](README.md).

## 1. Tujuan

Satu sumber data produk, stok, dan pembelian untuk ANA Food, ANA Shop, dan ANA Furniture, sebagai fondasi untuk B2B (Fase 2), kasir (Fase 3), dan toko online (Fase 4).

## 2. Ruang lingkup

**Masuk Fase 1**

1. Backoffice pindah ke `/admin-panel` (login staf: `/admin-panel/login`). Link lama (`/login`, `/dashboard`) diarahkan ke alamat baru. Aplikasi yang sudah di-install di HP perlu di-install ulang. `/` sementara berisi landing page sederhana (logo induk + tiga bisnis).
2. Pengaturan perusahaan: ABN, alamat dokumen, GST, penomoran dokumen, batas persetujuan.
3. Produk: kategori, merek, varian, satuan, barcode, foto, kode pajak, harga dasar, HPP.
4. Supplier, termasuk supplier luar negeri.
5. Pelanggan (data inti).
6. Lokasi stok dan rak.
7. Pembelian: PO (lokal dan impor), persetujuan, kirim PDF ke supplier, penerimaan barang, biaya impor, retur ke supplier.
8. Stok: daftar dan kartu stok, transfer, penyesuaian, stock opname, stok minimum, kedaluwarsa.
9. Label barcode dan integrasi printer label.
10. Input data awal: form cepat, template Excel/CSV, stock opname awal.
11. Notifikasi dan activity log untuk semua aksi baru.
12. Standar tampilan mobile `renderMobileCard`, termasuk halaman yang sudah ada.

**Belum masuk:** level harga, kredit, salesman (Fase 2); kasir, Square, DP (Fase 3); toko online, keranjang, ongkir (Fase 4); tagihan dan pembayaran supplier, hutang, jurnal (Fase 5).

**Sesi admin:** login dan cookie sesi staf dipisah dari pelanggan walaupun satu domain. Keamanan yang sudah ada (2FA, limit login, batas umur sesi) tetap berlaku.

## 3. Data master

### 3.1 Pengaturan perusahaan

| Pengaturan | Catatan |
|---|---|
| ABN, nama legal, alamat, telepon, email | Tampil di PO dan dokumen lain |
| Terdaftar GST (on/off) | Off: semua dokumen tanpa GST, kode pajak diabaikan |
| Harga termasuk GST (on/off) | Cara harga diinput dan ditampilkan |
| Prefix nomor dokumen | Default kode perusahaan, contoh `FOOD-PO-2026-00001` |
| Batas persetujuan PO & penyesuaian | Contoh: PO di atas $5,000 perlu disetujui. 0 = tanpa persetujuan |
| Lacak kedaluwarsa untuk produk baru | Default: on untuk ANA Food & ANA Shop, off untuk ANA Furniture |

Nomor dokumen berurutan tanpa loncat. Dokumen yang dibatalkan tetap ada dengan status Cancelled, tidak dihapus.

### 3.2 Kode pajak

GST 10% dan GST-free 0%, dipilih per produk. Bisa ditambah kalau nanti perlu. Produk mana yang bebas GST sebaiknya dikonfirmasi ke akuntan.

### 3.3 Produk

Struktur: **Produk → Varian (SKU) → Satuan**. Produk dibuat per perusahaan.

| Lapis | Isi |
|---|---|
| Produk | Nama, deskripsi, kategori (maks. 2 tingkat), merek (opsional), kode pajak, foto, jenis (barang stok / jasa), status aktif/arsip |
| Varian (SKU) | Kode SKU (unik per perusahaan), atribut (mis. Colour: Grey), harga jual dasar, harga beli awal, HPP rata-rata (otomatis), berat & dimensi (opsional), lacak kedaluwarsa (ya/tidak) |
| Satuan | Satuan dasar (mis. Pcs) + satuan lain beserta isinya (Carton = 24 Pcs). Tiap satuan bisa punya barcode sendiri |

- Produk tanpa varian otomatis punya satu SKU; bagian varian tidak ditampilkan.
- Jenis "jasa" tidak punya stok (contoh: jasa pasang furniture, ongkir).
- Barang tanpa barcode pabrik dibuatkan barcode internal.
- Stok selalu disimpan dalam satuan dasar.
- Barcode yang sama boleh ada di dua perusahaan, karena katalog tiap perusahaan berdiri sendiri.

Contoh:

| Perusahaan | Produk | SKU | Satuan |
|---|---|---|---|
| ANA Food | Jasmine Rice 5kg | RICE-JSM-5 | Pcs; Carton = 4 Pcs |
| ANA Shop | Instant Noodles | NDL-FRY | Pcs; Pack = 5 Pcs |
| ANA Furniture | Oslo 3-Seater Sofa | SOFA-OSL-GRY, SOFA-OSL-BLU | Pcs |

### 3.4 Supplier (per perusahaan)

Kode, nama, ABN (supplier lokal), negara, mata uang default (AUD, USD, CNY, dst.), kontak, email (tujuan kirim PO), telepon, alamat, termin bayar (hari), catatan, status aktif. Per SKU tersimpan kode barang di supplier dan harga beli terakhir (terisi otomatis dari PO).

### 3.5 Pelanggan

| Lapis | Isi |
|---|---|
| Pelanggan (bersama 3 perusahaan) | Nama / nama bisnis, perorangan atau bisnis, ABN, email (unik, untuk login online di Fase 4), telepon |
| Profil per perusahaan | Kode pelanggan, status (aktif/diblokir), catatan. Fase 2 menambah level harga, tempo, limit kredit, salesman |
| Alamat per perusahaan | Label, penerima, telepon, alamat, suburb, state, postcode, instruksi kirim, alamat default |

- Staf hanya melihat pelanggan yang punya profil di perusahaannya.
- Saat menambah pelanggan, sistem memberi peringatan jika email, telepon, atau ABN sudah terdaftar.
- Karena satu akun dipakai tiga perusahaan, kebijakan privasi toko online perlu menyebut bahwa data dibagi di dalam grup (Fase 4).

### 3.6 Lokasi stok

- **Lokasi**: Gudang Bersama (stok ketiga perusahaan), Toko ANA Shop (stok ANA Shop), Showroom ANA Furniture (stok ANA Furniture). Toko dan showroom punya stok sendiri yang diisi dari gudang lewat transfer. Lokasi baru bisa ditambah nanti.
- **Rak** (opsional): kode seperti `A-01-03`. Rak hanya alamat default barang, untuk memudahkan mencari dan mengambil barang. Stok tidak dihitung per rak supaya tetap sederhana.

## 4. Stok

### 4.1 Aturan dasar

- Stok dicatat per **perusahaan × lokasi × SKU**, ditambah batch untuk barang yang lacak kedaluwarsa.
- Setiap perubahan stok adalah satu baris mutasi yang tidak bisa diubah atau dihapus: penerimaan, retur supplier, transfer, penyesuaian, opname, saldo awal (nanti: penjualan dan retur penjualan). Kesalahan dikoreksi dengan mutasi baru.
- Stok tidak boleh minus.
- HPP memakai rata-rata bergerak per SKU per perusahaan dalam AUD, dihitung ulang setiap barang diterima (termasuk biaya impor). Setiap mutasi menyimpan nilai HPP-nya, sehingga siap dipakai untuk akuntansi di Fase 5.
- Batch & kedaluwarsa dipakai di ANA Food dan ANA Shop, bisa dimatikan per SKU (mis. barang non-makanan). Sistem menyarankan batch yang kedaluwarsa paling dulu untuk dikeluarkan lebih dulu (FEFO).

### 4.2 Fitur

| Fitur | Ringkas |
|---|---|
| Stock list | Filter perusahaan, lokasi, kategori; status stok rendah, habis, akan kedaluwarsa |
| Kartu stok | Riwayat mutasi per SKU dengan saldo berjalan |
| Transfer antar lokasi | Draft → Sent (stok keluar dari asal) → Received (stok masuk ke tujuan; selisih dicatat) |
| Penyesuaian | Alasan wajib (rusak, kedaluwarsa, hilang, salah input). Di atas batas nilai perlu persetujuan |
| Stock opname | Buat sesi per lokasi (opsional per kategori) → hitung dengan scan HP tanpa melihat jumlah sistem → review selisih (qty & nilai) → setujui → penyesuaian otomatis. Gudang tidak perlu ditutup karena jumlah sistem dicatat saat tiap barang dihitung |
| Stok minimum | Per SKU per lokasi. Daftar barang di bawah minimum dengan tombol "Create PO", dikelompokkan per supplier |
| Kedaluwarsa | Daftar batch yang kedaluwarsa dalam 30/60/90 hari |

### 4.3 Scan barcode

Bisa memakai kamera HP langsung dari browser, atau scanner USB/Bluetooth (bekerja seperti keyboard). Dipakai di pencarian produk, form produk, penerimaan, transfer, opname, dan cetak label. Dukungan scan kamera di iPhone dan Android akan diuji saat implementasi.

### 4.4 Staf gudang dan tiga perusahaan

Layar gudang (stok, penerimaan, transfer, opname) menampilkan sekaligus semua perusahaan yang boleh diakses user, dengan label perusahaan di setiap kartu, jadi tidak perlu ganti perusahaan bolak-balik. Data master (produk, supplier, PO) tetap mengikuti perusahaan aktif.

## 5. Pembelian

### 5.1 Purchase order (PO)

- **Isi:** supplier, mata uang (default dari supplier), lokasi tujuan (default Gudang Bersama), tanggal, perkiraan tiba, catatan.
- **Baris:** SKU, satuan (mis. Carton), qty, harga, diskon %, kode pajak. Total berisi subtotal, GST, dan total.
- **Status:** Draft → Awaiting approval (jika di atas batas) → Approved → Sent → Partially received → Received → Closed. Bisa Cancelled selama belum ada penerimaan.
- PDF dikirim ke email supplier langsung dari sistem, dengan salinan ke pembuat PO.
- Perubahan setelah Approved harus disetujui ulang.

### 5.2 Pembelian impor (fleksibel)

Untuk PO lokal (AUD), bagian ini tidak tampil sama sekali.

- **Mata uang asing:** PO bisa dalam mata uang supplier. Nilai AUD tetap ditampilkan.
- **Kurs:** diisi manual. Kurs perkiraan di PO, kurs aktual saat barang diterima. HPP selalu dihitung dalam AUD.
- **Biaya impor:** freight, asuransi, bea masuk, biaya customs broker, dan biaya lain. Bisa ditambahkan saat penerimaan atau sesudahnya, karena tagihan forwarder sering datang belakangan. Biaya dibagi ke barang berdasarkan nilai (default), qty, berat, atau volume. HPP stok yang masih ada diperbarui otomatis. Jika sebagian barang sudah terjual, selisihnya dicatat untuk penyesuaian HPP penjualan di Fase 5.
- **GST impor:** dicatat terpisah dan tidak masuk HPP, karena bagi perusahaan terdaftar GST umumnya bisa diklaim kembali. Perlu dikonfirmasi ke akuntan.

### 5.3 Penerimaan barang

- Semua barang masuk lewat PO; stok awal masuk lewat stock opname awal atau import.
- Penerimaan bisa sebagian dan beberapa kali. Qty diterima tidak boleh melebihi sisa PO.
- Saat menerima: scan untuk menambah qty, isi batch dan tanggal kedaluwarsa jika perlu, nomor surat jalan/invoice supplier, foto surat jalan (opsional), dan catatan barang rusak.
- Saat diposting: stok bertambah, HPP diperbarui, status PO berubah, lalu muncul tawaran cetak label.

### 5.4 Retur ke supplier

Pilih supplier, SKU/batch, qty, dan alasan; stok berkurang sesuai HPP. Nota kredit dari supplier dicatat di Fase 5.

## 6. Label barcode & integrasi printer

### 6.1 Dua cara cetak

Diatur per printer di Settings, jadi sistem tidak terkunci ke satu merek.

| Cara | Cara kerja | Kelebihan | Kekurangan |
|---|---|---|---|
| PDF | Sistem membuat PDF seukuran label, lalu dicetak lewat dialog print browser | Tanpa install apa pun; bisa printer merek apa saja | Selalu ada dialog print; ukuran kertas di-set sekali di driver printer |
| Langsung (ZPL) | Sistem mengirim perintah ZPL ke printer lewat aplikasi kecil di PC: Zebra Browser Print (gratis, khusus printer Zebra) atau QZ Tray (untuk printer lain yang mendukung ZPL) | Sekali klik, cepat untuk ratusan label, hasil presisi | Perlu install aplikasi di PC yang terhubung ke printer. QZ Tray versi gratis menampilkan dialog konfirmasi; tanpa dialog perlu lisensi berbayar |

### 6.2 Print station (cetak dari HP)

PC di gudang yang terhubung ke printer membuka halaman "Print station" dan dibiarkan terbuka. Label yang dicetak dari HP atau tablet (mis. setelah penerimaan barang) masuk antrean dan keluar otomatis di printer itu. Riwayat cetak tersimpan dan bisa dicetak ulang. Print station butuh cara cetak Langsung (ZPL).

### 6.3 Template label

Isi dan ukuran bisa diatur. Default:

| Label | Ukuran | Isi |
|---|---|---|
| Produk | 50 × 25 mm | Nama, varian, SKU, barcode, harga (opsional, mis. untuk ANA Shop) |
| Batch | 50 × 25 mm | Seperti label produk + nomor batch & tanggal kedaluwarsa |
| Rak | 100 × 50 mm | Kode rak + barcode |
| Pengiriman (Fase 2/4) | 100 × 150 mm | Penerima, alamat, nomor order, barcode |

### 6.4 Rekomendasi printer

Printer thermal desktop **lebar 4 inci** yang mendukung **ZPL** dan punya **Ethernet atau Wi-Fi**. Satu printer bisa mencetak semua label di atas, termasuk label pengiriman 100 × 150 mm, dan bisa dipakai bersama.

- Contoh: Zebra ZD421, lebar cetak 104 mm pada 203 dpi ([spesifikasi](https://www.zebra.com/us/en/products/spec-sheets/printers/desktop/zd421-series.html)).
- [Estimasi] Harga model direct thermal di toko Australia sekitar AUD 810–850 ([Bunnings](https://www.bunnings.com.au/zebra-zd421-desktop-direct-thermal-printer-monochrome-portable-label-receipt-print-ethernet-usb_p0835669), [Triton](https://tritonstore.com.au/zebra-zd421d-bt-usb-wifi-mod-s-desktop-printer-203-dpi/), Desember 2026). Cek SKU dan konektivitasnya saat membeli, karena tiap varian berbeda.
- Direct thermal (tanpa ribbon) cukup untuk label produk dan pengiriman, tapi lama-lama pudar kena panas atau sinar matahari. Thermal transfer (pakai ribbon) lebih awet, cocok untuk label rak dan furniture.

Sumber alat cetak: [Zebra Browser Print](https://www.zebra.com/us/en/support-downloads/software/printer-software/browser-print.html), [QZ Tray](https://qz.io/). Lisensi dan versi terbaru dicek ulang saat implementasi.

## 7. Data awal

Belum ada data, jadi input dibuat secepat mungkin:

- **Form cepat:** duplikat produk; buat varian sekaligus dari kombinasi atribut (mis. 3 warna × 2 ukuran); isi barcode dengan scan kamera; ambil foto langsung dari kamera HP.
- **Template Excel/CSV** (dengan contoh dan petunjuk) untuk input massal produk (termasuk satuan dan barcode), supplier, dan pelanggan. Alurnya: unggah → pratinjau dengan daftar error per baris → simpan semua atau tidak sama sekali.
- **Stok awal:** setelah produk dibuat, lakukan stock opname awal per lokasi. Hasil hitung yang disetujui menjadi saldo awal, dengan HPP awal dari harga beli awal per SKU.
- **Opsional:** server uji (staging) berisi data contoh untuk latihan staf sebelum go-live.

## 8. Hak akses

Role default (bisa diubah per perusahaan):

| Role | Akses |
|---|---|
| Administrator | Semua |
| Purchasing | Supplier, PO (buat & kirim), biaya impor, lihat stok dan HPP |
| Warehouse | Penerimaan, transfer, usulan penyesuaian, hitung opname, cetak label; lihat produk tanpa HPP |

Permission khusus: setujui PO, setujui penyesuaian & opname, lihat HPP dan harga beli, import data, kelola printer.

## 9. Notifikasi

| Kejadian | Penerima |
|---|---|
| PO menunggu persetujuan | Penyetuju |
| PO disetujui / ditolak | Pembuat PO |
| Barang diterima (sebagian/penuh) | Pembuat PO |
| Transfer dikirim | Staf lokasi tujuan |
| Transfer diterima dengan selisih | Administrator |
| Stok di bawah minimum (ringkasan harian) | Purchasing |
| Batch akan kedaluwarsa (ringkasan mingguan) | Warehouse & Purchasing |
| Selisih opname menunggu persetujuan | Penyetuju |
| Print station offline saat ada antrean | Warehouse |

Semua aksi tercatat di Activity log (user, email, IP, keterangan), termasuk perubahan harga, HPP, kurs, dan kode pajak.

## 10. Menu admin

| Menu | Layar |
|---|---|
| Dashboard | Ditambah: stok rendah, PO menunggu persetujuan, barang dijadwalkan tiba hari ini, akan kedaluwarsa |
| Products | Daftar, detail (info, varian, satuan & barcode, stok per lokasi, kartu stok), form, kategori, merek, import |
| Stock | Stok, transfer, penyesuaian, stock opname, kedaluwarsa |
| Purchasing | PO, penerimaan barang, biaya impor, retur supplier, saran pembelian |
| Suppliers | Daftar, detail (PO terbuka, riwayat harga), form |
| Customers | Daftar, detail, form |
| Labels | Cetak label, antrean & riwayat cetak, Print station |
| Settings | Perusahaan & GST, lokasi & rak, kode pajak, printer & template label, penomoran |

## 11. Urutan pengerjaan

Fase 1 dikerjakan dalam lima tahap. Setiap tahap dites, di-push, dan bisa Anda coba sebelum lanjut ke tahap berikutnya.

1. `/admin-panel`, pengaturan perusahaan & GST, standar `renderMobileCard` (termasuk halaman lama).
2. Produk (kategori, merek, varian, satuan, barcode, foto), supplier, pelanggan.
3. Lokasi & rak, mutasi stok, transfer, penyesuaian, stock opname (termasuk stok awal).
4. Pembelian: PO, persetujuan, PDF & email, penerimaan, impor & biaya impor, retur.
5. Label & integrasi printer, template import, notifikasi, dashboard.

## 12. Asumsi (bisa diubah)

- [Asumsi] Produk dan supplier dibuat per perusahaan, tidak dipakai bersama.
- [Asumsi] Batas persetujuan PO default $5,000.

## 13. Pertanyaan terbuka

1. Rekomendasi printer (Zebra 4 inci, ZPL, Ethernet/Wi-Fi) setuju? Pilih direct thermal atau thermal transfer?
2. Label produk ANA Shop perlu mencantumkan harga jual?
