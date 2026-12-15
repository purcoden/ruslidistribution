# Fase 2: B2B ANA Food (penjualan grosir)

Status: **draf untuk direview, belum dikerjakan**. Keputusan umum dan standar UI ada di [README.md](README.md). Fondasi dari Fase 1: produk, satuan & barcode, stok per lokasi & batch (FEFO), HPP rata-rata, pelanggan bersama, penomoran dokumen, notifikasi, activity log.

## 1. Tujuan

ANA Food bisa menerima pesanan dari toko dan wholesaler, mengambil barang di gudang, mengirim dengan kurir sendiri, membuat tax invoice, dan mencatat pembayaran serta piutang. Semua di backoffice `/admin-panel`. Portal pemesanan online `/ana-food` menyusul di Fase 4.

## 2. Ruang lingkup

**Masuk Fase 2**

1. Level harga (mis. Wholesale, Retail store, Key account) dan harga khusus per pelanggan atau per grup.
2. Pengaturan kredit per pelanggan: tempo bayar, limit kredit, status hold.
3. Salesman: pelanggan punya salesman; salesman melihat pelanggan dan pesanan miliknya.
4. Sales order → picking → dispatch → delivery → invoice → pembayaran.
5. Trip pengiriman: rute, urutan stop, bukti terima (foto dan tanda tangan di HP).
6. Tax invoice (PDF & email), credit note, pembayaran, alokasi ke invoice, statement pelanggan, umur piutang (aging).
7. Notifikasi dan activity log untuk semua aksi baru.

**Belum masuk:** kasir & Square (Fase 3); portal B2B online (Fase 4); jurnal, laporan keuangan, BAS (Fase 5). Fase 2 menyiapkan datanya, yaitu GST per baris, HPP per baris keluar, dan nomor dokumen berurutan.

## 3. Harga

| Sumber harga (urutan prioritas) | Contoh |
|---|---|
| Harga khusus pelanggan untuk SKU itu (opsional berlaku sampai tanggal) | Corner Mart: Jasmine rice 5 kg $11.40 |
| Harga level pelanggan untuk SKU itu | Level Wholesale: $11.80 |
| Aturan level: diskon % dari harga dasar | Level Key account: −8% |
| Harga dasar SKU (Fase 1) | $12.00 |

- Harga bisa berbeda per satuan, mis. per Carton lebih murah dari 4 × harga per Bag.
- Di sales order, staf melihat sumber harga yang dipakai. Perubahan harga manual di baris pesanan dicatat; [Asumsi] harga di bawah HPP perlu persetujuan.
- Harga mengikuti mode GST perusahaan (Fase 1).

## 4. Kredit & salesman

- Per pelanggan (profil ANA Food): level harga, salesman, tempo (mis. 14 hari, 30 hari, akhir bulan berikutnya), limit kredit, status **Active / On hold / Blocked**.
- Pesanan yang membuat piutang melebihi limit, atau pelanggan yang punya invoice lewat jatuh tempo, masuk **Awaiting approval** (izin setuju kredit).
- Salesman (role baru **Sales**): membuat pesanan untuk pelanggannya, melihat piutang pelanggannya, tidak melihat HPP. [Asumsi] Komisi tidak dihitung di Fase 2.

## 5. Alur pesanan

| Tahap | Isi | Stok |
|---|---|---|
| Sales order | Pelanggan, alamat kirim, tanggal kirim, baris SKU × satuan × qty × harga, catatan | Dicadangkan (reserved) dari stok tersedia |
| Approval | Hanya jika melewati limit kredit/harga di bawah batas | — |
| Picking | Daftar ambil diurutkan per rak, batch disarankan FEFO, scan barcode untuk konfirmasi; selisih (stok kurang) dicatat | — |
| Dispatch | Barang siap dikirim, masuk trip | Stok keluar, HPP tercatat |
| Delivery | Bukti terima: nama penerima, foto, tanda tangan; barang ditolak dicatat per baris | Barang ditolak kembali ke stok |
| Invoice | Dibuat otomatis saat dispatch atau saat terkirim (lihat pertanyaan terbuka) | — |

- Stok kurang saat pesanan: pilih **backorder** (sisa dikirim nanti) atau kirim sebagian dan tutup sisanya.
- Satu pesanan bisa dikirim dalam beberapa pengiriman; setiap pengiriman punya invoice sendiri.
- Retur dari pelanggan setelah invoice: credit note, barang masuk ke stok (bagus) atau ke penyesuaian (rusak).

## 6. Trip pengiriman

- Trip = tanggal, kendaraan, sopir, daftar stop (urutan bisa diatur), muatan per stop.
- Sopir membuka trip di HP: alamat & tombol peta, centang terkirim, foto, tanda tangan di layar, catat barang ditolak.
- Admin melihat status trip secara langsung. [Asumsi] Tanpa optimasi rute otomatis di Fase 2.

## 7. Invoice, pembayaran, piutang

- **Tax invoice** sesuai aturan ATO: tulisan "Tax invoice", identitas dan ABN penjual, tanggal, deskripsi barang dengan qty dan harga, GST, serta identitas atau ABN pembeli untuk penjualan $1,000 ke atas ([ATO: Tax invoices](https://www.ato.gov.au/businesses-and-organisations/gst-excise-and-indirect-taxes/gst/tax-invoices)). Format persisnya tetap perlu dicek akuntan.
- Pembayaran: bank transfer (dicatat manual atau dicocokkan dari file mutasi bank CSV), tunai, cek. Satu pembayaran bisa dialokasikan ke beberapa invoice; kelebihan bayar menjadi kredit pelanggan.
- Statement pelanggan (PDF & email) dan laporan umur piutang (current, 1–30, 31–60, 61–90, 90+ hari).
- Pengingat jatuh tempo ke pelanggan lewat email (bisa dimatikan per pelanggan).

## 8. Hak akses (default, bisa diubah)

| Role | Akses |
|---|---|
| Administrator | Semua |
| Sales (baru) | Pelanggan & pesanan miliknya, buat pesanan, lihat piutang pelanggannya |
| Warehouse | Picking, dispatch, retur barang masuk |
| Driver (baru) | Hanya trip miliknya: bukti terima |
| Accounts (baru) | Invoice, credit note, pembayaran, statement, setuju kredit |

## 9. Notifikasi

| Kejadian | Penerima |
|---|---|
| Pesanan menunggu persetujuan kredit | Penyetuju kredit |
| Pesanan disetujui/ditolak | Pembuat pesanan |
| Pesanan siap dipick (tanggal kirim besok) | Warehouse |
| Picking kurang stok | Pembuat pesanan & Purchasing |
| Barang ditolak saat pengiriman | Pembuat pesanan & Accounts |
| Invoice lewat jatuh tempo (ringkasan harian) | Accounts & salesman pelanggan |

## 10. Urutan pengerjaan (usulan)

1. Level harga, harga khusus, pengaturan kredit & salesman per pelanggan, role Sales/Driver/Accounts.
2. Sales order: harga otomatis, cadangan stok, cek kredit & persetujuan, PDF konfirmasi pesanan.
3. Picking & dispatch: pick list per rak, FEFO, scan, backorder, stok keluar dengan HPP.
4. Trip pengiriman & aplikasi sopir: bukti terima, barang ditolak.
5. Invoice & piutang: tax invoice PDF/email, credit note, pembayaran & alokasi, statement, aging, pengingat.

## 11. Pertanyaan terbuka

1. Berapa level harga yang dipakai sekarang, dan apakah dalam bentuk daftar harga tetap atau diskon % dari harga dasar?
2. Tempo bayar yang umum (mis. 7 hari, 14 hari, 30 hari, akhir bulan berikutnya)? Apa yang terjadi bila pelanggan melewati limit: tolak, atau tetap bisa dengan persetujuan?
3. Invoice dibuat saat barang **dikirim** (dispatch) atau saat **diterima** pelanggan?
4. Apakah salesman mendapat komisi yang perlu dihitung sistem?
5. Apakah ada minimum order atau ongkir untuk pelanggan grosir?
6. Bank yang dipakai (untuk format file mutasi CSV pencocokan pembayaran)?
