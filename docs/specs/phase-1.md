# Fase 1: Data master, WMS sederhana, pembelian

Status: **disetujui, dikerjakan bertahap (revisi 3)**. Keputusan umum dan standar UI ada di [README.md](README.md).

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
9. Label barcode dan harga: template PDF fleksibel untuk printer biasa (kertas stiker A4) atau printer label.
10. Input data awal: form cepat, template Excel/CSV, stock opname awal.
11. Notifikasi dan activity log untuk semua aksi baru.
12. Standar tampilan mobile `renderMobileCard`, termasuk halaman yang sudah ada.

**Belum masuk:** level harga, kredit, salesman (Fase 2); kasir, Square, DP (Fase 3); toko online, keranjang, ongkir (Fase 4); tagihan dan pembayaran supplier, hutang, jurnal (Fase 5).

**Sesi admin:** di Fase 1 hanya ada login staf. Login dan cookie sesi pelanggan dibuat terpisah bersama toko online di Fase 4. Keamanan yang sudah ada (2FA, limit login, batas umur sesi) tetap berlaku di `/admin-panel`.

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

## 6. Label barcode & harga

### 6.1 Cara cetak: PDF fleksibel

Mirip plugin label WooCommerce: pilih template kertas, isi label, jumlah, lalu sistem membuat PDF yang siap dicetak. Bisa dipakai dengan printer apa saja.

| Kertas | Printer | Catatan |
|---|---|---|
| Kertas stiker A4 (mis. 24 atau 65 label per lembar) | Printer kantor biasa, laser disarankan | Ada pilihan "mulai dari label ke-N" supaya lembar yang sudah terpakai sebagian bisa dipakai lagi |
| Roll label (satu label per halaman) | Printer label merek apa pun yang punya driver | Untuk kalau nanti membeli printer label |

- Template kertas dibuat berdasarkan ukuran: jumlah kolom & baris, ukuran label, margin, jarak antar label. Preset disesuaikan dengan kertas stiker yang Anda beli, dan bisa buat template sendiri.
- Dari HP: PDF dibuka lalu dicetak lewat menu print HP, ke printer Wi-Fi yang mendukung AirPrint (iPhone) atau Mopria (Android).
- Barcode dicetak sebagai vektor supaya tajam. Barang tanpa barcode pabrik memakai barcode internal (Code 128).

**Belum dikerjakan (opsional, kalau nanti membeli printer label):** cetak langsung tanpa dialog (ZPL lewat [Zebra Browser Print](https://www.zebra.com/us/en/support-downloads/software/printer-software/browser-print.html) atau [QZ Tray](https://qz.io/)) dan print station untuk cetak dari HP ke printer gudang.

### 6.2 Jenis label

| Label | Isi | Harga |
|---|---|---|
| Label rak (ANA Shop) | Nama, ukuran/isi, harga, harga per satuan (mis. $/kg), barcode | Ya |
| Price tag (ANA Furniture) | Nama, varian, harga, SKU, barcode | Ya |
| Stiker barang | Nama, varian, SKU, barcode; batch & kedaluwarsa jika dilacak | Default tidak. Bisa diaktifkan per template, mis. untuk barang curah/repack tanpa barcode pabrik |
| Label rak gudang | Kode rak + barcode | Tidak |
| Label karton/barang ANA Food | Nama, SKU, isi karton, barcode, batch & kedaluwarsa | Tidak, karena harga B2B berbeda per pelanggan |

Alasan harga utama di label rak, bukan di stiker tiap barang:

- Kalau harga berubah, cukup cetak ulang label rak, tidak perlu menempel ulang semua barang.
- Kalau terpajang lebih dari satu harga untuk barang yang sama, toko wajib menjual dengan harga terendah atau menarik barang itu sampai harganya dibetulkan ([ACCC: multiple pricing](https://www.accc.gov.au/business/selling-products-and-services/small-business-toolkit/pricing-and-unfair-selling-practices/multiple-pricing)). Stiker harga lama di barang jadi risiko rugi.
- Harga per satuan (unit price) wajib untuk toko grocery di atas 1.000 m² dan untuk toko grocery online yang menjual kategori minimum tertentu ([ACCC: Unit Pricing Code](https://www.accc.gov.au/business/industry-codes/unit-pricing-code)). Toko online ANA Shop mungkin termasuk, jadi sistem disiapkan untuk itu. Cakupan pastinya perlu dicek ke penasihat, karena aturan ini sedang ditinjau ulang.

### 6.3 Cetak ulang otomatis

Setiap harga jual berubah, label yang terdampak masuk ke daftar "Labels to reprint", jadi harga di rak selalu sama dengan harga di kasir.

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

Permission khusus: setujui PO, setujui penyesuaian & opname, lihat HPP dan harga beli, import data, kelola template label.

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
| Labels | Cetak label, label yang perlu dicetak ulang |
| Settings | Perusahaan & GST, kode pajak, lokasi & rak, template label, penomoran |

## 11. Urutan pengerjaan

Fase 1 dikerjakan dalam lima tahap. Setiap tahap dites, di-push, dan bisa Anda coba sebelum lanjut ke tahap berikutnya. Pengaturan ditambahkan bersama fitur yang memakainya, supaya tidak ada pengaturan yang belum berfungsi.

1. `/admin-panel` dan landing page; pengaturan perusahaan (ABN, alamat, kontak) & GST; kode pajak; standar `renderMobileCard` (termasuk halaman lama). **Selesai.**
2. Produk (kategori, merek, varian, satuan, barcode, foto), supplier, pelanggan. Pengaturan: lacak kedaluwarsa untuk produk baru. **Selesai.** Catatan pelaksanaan:
   - Lacak kedaluwarsa disimpan per **produk** (berlaku untuk semua SKU-nya), bukan per SKU. Lebih sederhana untuk input; bisa dipecah per SKU nanti jika dibutuhkan.
   - Scan barcode dengan kamera HP menyusul di tahap 3 (komponen scan bersama untuk stok & penerimaan). Tahap 2 mendukung scanner USB/Bluetooth dan ketik manual.
   - Harga disimpan sesuai mode GST perusahaan. Setelah ada produk berharga, pilihan "harga termasuk GST" dikunci agar harga tidak bergeser 10%.
   - Kategori & merek dikelola dengan izin ubah produk; hapus kategori/merek yang tidak dipakai dan arsip produk memakai izin hapus produk.
3. Lokasi & rak, mutasi stok, transfer, penyesuaian, stock opname (termasuk stok awal). Pengaturan: penomoran dokumen, batas persetujuan penyesuaian. **Selesai.** Catatan pelaksanaan:
   - Stok dicatat per perusahaan × lokasi × SKU (+ batch untuk produk berkedaluwarsa), **tidak per rak**. Rak hanya posisi default SKU di lokasi itu (diatur di kartu stok).
   - Transfer: stok keluar dari asal saat **dikirim**, masuk ke tujuan saat **diterima**. Selisih (diterima lebih sedikit) dicatat dan administrator diberi notifikasi; sisa tidak dikembalikan otomatis.
   - Penyesuaian: pembuat yang punya izin setuju langsung memposting. Batas 0 = tidak perlu persetujuan.
   - Opname buta: jumlah sistem diambil saat item dihitung, tampil hanya untuk penyetuju setelah dikirim. Item yang tidak dihitung **tidak diubah** dan ditandai "Not counted".
   - Opname stok awal memakai harga pokok awal produk (initial cost) sebagai nilai.
   - Scan kamera memakai BarcodeDetector bawaan browser, atau ZXing sebagai cadangan (iPhone). Kamera hanya jalan di **https** (atau localhost).
   - Peran bawaan baru: **Purchasing** dan **Warehouse** (bisa diubah di Roles).
4. Pembelian: PO, persetujuan, PDF & email, penerimaan, impor & biaya impor, retur. Pengaturan: batas persetujuan PO. **Selesai.** Catatan pelaksanaan:
   - Batas persetujuan dibandingkan dengan total PO dalam **AUD termasuk GST**. PO dari pengguna yang punya izin setuju langsung disetujui saat diajukan.
   - PO yang sudah disetujui/dikirim lalu diubah kembali ke **draft** (revisi +1) dan perlu disetujui ulang.
   - Kurs disimpan sebagai **mata uang asing per 1 AUD** (mis. USD 0.65). Harga pokok penerimaan memakai kurs pada PO/penerimaan; PO tidak bisa diterima melebihi sisa pesanan.
   - Jika perusahaan tidak terdaftar GST, GST pembelian masuk ke harga pokok.
   - Biaya impor (freight, insurance, duty, broker, lainnya) dibagi per nilai, jumlah, berat, atau volume. Hanya bagian untuk stok yang **masih ada** yang menaikkan harga rata-rata; sisanya dicatat "unapplied" untuk dibukukan di Fase 5. GST impor dicatat terpisah (bukan biaya).
   - Retur ke supplier mengeluarkan stok pada harga rata-rata.
   - Kode barang supplier diisi di baris PO dan diingat per supplier bersama harga terakhir.
   - Penerimaan butuh izin lihat pembelian + ubah stok (peran Warehouse). Email PO butuh pengaturan `MAIL_*`.
   - Tawaran cetak label setelah penerimaan menyusul di tahap 5.
5. Label & template PDF, template import, notifikasi, dashboard. **Selesai.** Catatan pelaksanaan:
   - Menu **Labels**: Print, To reprint, Templates. Template bawaan per perusahaan: label rak A4 21, price tag A4 8, stiker barang A4 65 dan roll 50 × 25 mm, label karton A4 8, label rak gudang A4 24. Ukuran A4 adalah ukuran umum; **cocokkan dengan kotak kertas stiker yang dibeli** lalu tes cetak di kertas biasa dengan "Draw label outlines".
   - Barcode dicetak vektor: EAN-13/UPC-A/EAN-8 bila check digit valid, selain itu Code 128.
   - Harga di label rak & price tag selalu **termasuk GST** (harga yang dibayar pelanggan). Harga per satuan dari "net content" produk: per kg / L untuk isi ≥ 1 kg / 1 L, per 100 g / 100 mL di bawahnya, per item untuk multipack. [Asumsi] Aturan ini perlu dicek ke penasihat bila ANA Shop masuk cakupan Unit Pricing Code.
   - Setiap perubahan harga jual barang stok masuk ke "To reprint"; mencetak dari daftar itu menghapusnya.
   - Penerimaan barang menampilkan tombol "Print labels" (satu label per unit diterima, dengan batch & kedaluwarsa). Label rak gudang dicetak dari Settings → Locations.
   - Import: produk (satu baris per SKU; baris dengan nama produk sama menjadi varian), supplier, pelanggan. Template .xlsx (sheet contoh + petunjuk) dan .csv. Maks. 1.000 baris per file. Import hanya **menambah** data baru, tidak mengubah yang sudah ada. Pelanggan yang emailnya sudah ada di perusahaan lain ditambahkan ke perusahaan ini, bukan dibuat ganda. Izin: **Data import: create** + izin tambah modul terkait (bawaan: hanya Administrator).
   - Notifikasi terjadwal (butuh cron `schedule:run`): ringkasan stok di bawah minimum setiap hari 06:40 untuk Purchasing; ringkasan batch kedaluwarsa ≤ 30 hari setiap Senin 06:50 untuk Warehouse & Purchasing.
   - Dashboard menambah "Labels to reprint".

## 12. Asumsi (bisa diubah)

- [Asumsi] Produk dan supplier dibuat per perusahaan, tidak dipakai bersama.
- [Asumsi] Batas persetujuan PO default $5,000.

## 13. Pertanyaan terbuka

Tidak ada untuk saat ini.
