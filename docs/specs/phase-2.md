# Fase 2: B2B ANA Food (penjualan grosir)

Status: **disetujui, dikerjakan bertahap (revisi 2)**. Keputusan umum dan standar UI ada di [README.md](README.md). Fondasi dari Fase 1: produk, satuan & barcode, stok per lokasi & batch (FEFO), HPP rata-rata, pelanggan bersama, penomoran dokumen, notifikasi, activity log.

## 1. Tujuan

ANA Food bisa menerima pesanan dari toko dan wholesaler, mengambil barang di gudang, mengirim dengan kurir sendiri, membuat tax invoice, dan mencatat pembayaran serta piutang. Semua di backoffice `/admin-panel`. Portal pemesanan online `/ana-food` menyusul di Fase 4.

## 2. Ruang lingkup

**Masuk Fase 2**

1. Level harga (mis. Wholesale, Retail store, Key account) dan harga khusus per pelanggan atau per grup.
2. Tempo bayar dan pengaturan kredit per pelanggan: tempo, limit kredit, status hold.
3. Sales order → picking → dispatch → delivery → invoice → pembayaran.
4. Trip pengiriman: rute, urutan stop, bukti terima (foto dan tanda tangan di HP).
5. Tax invoice (PDF & email), credit note, pembayaran, alokasi ke invoice, statement pelanggan, umur piutang (aging).
6. Notifikasi dan activity log untuk semua aksi baru.

**Belum masuk:** kasir & Square (Fase 3); portal B2B online (Fase 4); jurnal, laporan keuangan, BAS (Fase 5). Fase 2 menyiapkan datanya, yaitu GST per baris, HPP per baris keluar, dan nomor dokumen berurutan.

## 3. Harga

Dimulai dengan **3 level harga** (nama bisa diubah; level bisa ditambah nanti). Setiap harga bisa **tetap** ($) atau **diskon %** dari harga dasar.

| Sumber harga (urutan prioritas) | Contoh |
|---|---|
| Harga khusus pelanggan untuk SKU itu, opsional berlaku sampai tanggal tertentu | Corner Mart: Jasmine rice 5 kg $11.40, atau −5% |
| Harga level untuk SKU itu | Level 2: $11.80, atau −3% |
| Diskon umum level | Level 3: −8% untuk semua barang |
| Harga dasar SKU (Fase 1) | $12.00 |

- Harga bisa diatur per satuan (mis. per Carton lebih murah dari 4 × harga per Bag). Harga tanpa satuan berlaku per satuan dasar dan dikalikan isi satuan.
- Di sales order, staf melihat sumber harga yang dipakai. Harga di baris pesanan bisa diubah manual dan dicatat. [Asumsi] Harga di bawah HPP perlu persetujuan.
- Harga mengikuti mode GST perusahaan (Fase 1).

## 4. Tempo bayar & kredit

- **Tempo bayar** dikelola di Settings dan bisa ditambah sendiri. Jenisnya: *x hari setelah invoice*, *x hari setelah akhir bulan* (EOM), atau *bayar di muka / COD*. Bawaan: COD, 7 hari, 14 hari, 30 hari, 30 hari EOM. Satu tempo menjadi default perusahaan.
- Per pelanggan: level harga, tempo (kosong = default), limit kredit (kosong = tanpa limit), status **Active / On hold / Blocked**.
- Cek kredit saat pesanan (piutang + pesanan baru > limit, atau ada invoice lewat jatuh tempo). Pilihan per perusahaan, bisa di-override per pelanggan: **hanya peringatan**, **perlu persetujuan** (default), atau **tolak**.
- Form pesanan menampilkan sisa kredit, invoice lewat jatuh tempo, dan tempo pelanggan supaya staf tahu sebelum menyimpan.
- Tidak ada sistem salesman. Pesanan mencatat siapa yang membuatnya.

## 4a. Aturan pesanan (fleksibel)

- Minimum order dan ongkir: setelan perusahaan (minimum nilai pesanan, ongkir tetap, gratis ongkir di atas nilai tertentu), bisa di-override per pelanggan. Minimum order bisa **peringatan** atau **tolak**.
- Waktu invoice: setelan perusahaan, **saat dispatch** (default, invoice ikut barang) atau **saat barang diterima**. Barang yang ditolak saat pengiriman otomatis menjadi credit note bila invoice sudah dibuat.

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
- Pembayaran: bank transfer, tunai, cek, dicatat manual. Pencocokan dari file mutasi bank dibuat dengan format CSV umum (tanggal, keterangan, jumlah) dulu; format bank tertentu menyusul. Satu pembayaran bisa dialokasikan ke beberapa invoice; kelebihan bayar menjadi kredit pelanggan.
- Statement pelanggan (PDF & email) dan laporan umur piutang (current, 1–30, 31–60, 61–90, 90+ hari).
- Pengingat jatuh tempo ke pelanggan lewat email (bisa dimatikan per pelanggan).

## 8. Hak akses (default, bisa diubah)

| Role | Akses |
|---|---|
| Administrator | Semua |
| Sales (baru) | Pelanggan, buat & ubah pesanan, lihat piutang |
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
| Invoice lewat jatuh tempo (ringkasan harian) | Accounts |

## 10. Urutan pengerjaan

1. Level harga & harga khusus, tempo bayar, pengaturan kredit per pelanggan. **Selesai.**
   - Settings → Price levels: 3 level awal (maks. 10), % off umum + harga per item & unit (tetap atau % off).
     Harga per base unit dikali isi unit; harga khusus untuk unit (Carton) menang.
   - Urutan harga: harga khusus pelanggan (sampai tanggal) → harga item di level → % off level → harga dasar.
     Level nonaktif = harga dasar.
   - Settings → Payment terms: hari / EOM / COD, satu default (tidak bisa dimatikan), nonaktif bukan hapus.
     Kebijakan lewat limit per perusahaan (default "Needs approval"), bisa diganti per pelanggan.
   - Halaman pelanggan → Prices & credit: level, tempo, limit (kosong = tanpa limit), kebijakan, harga khusus.
     Status pelanggan baru: "On hold" (order perlu persetujuan, dipakai di tahap 2).
   - Halaman produk: tabel "Prices by level". Izin baru `pricing.view/update` (default hanya Administrator).
   - [Asumsi] Pemakaian limit & tempo saat order/invoice dikerjakan di tahap 2 dan 5.
2. Sales order: harga otomatis, cadangan stok, cek kredit & persetujuan, PDF konfirmasi pesanan. Role Sales. **Selesai (versi sederhana).**
   - Menu Sales → Sales orders. Pelanggan dicari dari nama/kode/email/ABN; alamat kirim, tanggal kirim, PO pelanggan.
   - Harga, GST, total, stok tersedia dan posisi kredit dihitung di server (`OrderPricer`, `CreditCheck`); form hanya menampilkan hasil preview.
   - Harga bisa diubah manual (tercatat "manual" + harga yang ditawarkan). Harga di bawah HPP, pelanggan On hold, atau lewat limit kredit (kebijakan "needs approval") membuat order **Waiting for approval**; pemegang `orders.approve` yang menyimpan sendiri otomatis disetujui.
   - Kebijakan "Not allowed" menolak simpan; pelanggan Blocked tidak bisa order; "Warn only" tetap disimpan dengan catatan di log.
   - Cadangan stok = sisa order terbuka (tanpa kolom terpisah): tersedia = stok − reservasi. Stok kurang tetap bisa dipesan (backorder) dan ditandai "Short".
   - Order bisa diubah/dibatalkan selama belum ada barang terkirim. PDF konfirmasi (bukan tax invoice). Role baru: Sales, Finance, Cashier; izin baru `orders`, `deliveries`, `invoices`, `pos`.
   - Disederhanakan: minimum order & ongkir ditunda; kewajiban piutang (`Receivables`) bernilai 0 sampai invoice ada (tahap 4).
3. Picking & dispatch: pick list per rak, FEFO, scan, backorder, stok keluar dengan HPP.
4. Trip pengiriman & aplikasi sopir: bukti terima, barang ditolak. Role Driver.
5. Invoice & piutang: tax invoice PDF/email, credit note, pembayaran & alokasi, statement, aging, pengingat, CSV mutasi bank. Role Accounts.

## 11. Keputusan

1. Level harga: 3 level dulu; harga tetap atau diskon %.
2. Tempo & limit kredit: dinamis (tempo dikelola sendiri; aksi saat lewat limit bisa dipilih).
3. Invoice: setelan, default saat dispatch.
4. Tidak ada sistem salesman.
5. Minimum order & ongkir: fleksibel, per perusahaan dan per pelanggan.
6. Mutasi bank: format CSV umum dulu.

## Stages 3–4 notes: delivery, invoices, payments, receivables

- Dispatch (`sales.orders.dispatch`) locks the order, takes stock out FEFO via `StockLedger` (`sale`), completes the order and issues the invoice at dispatch.
- Credit notes are `invoices` rows with `type=credit_note`; optional restock (not for batch-tracked items).
- Payments allocate oldest-first or to chosen invoices; unallocated amounts offset what a customer owes.
- Receivables: aging buckets and a per-customer statement PDF.
- [Asumsi] Invoice layout and GST wording need an accountant's review.

## POS notes

- `/admin-panel/pos`: full-screen cashier (F2 focus search, F4 pay). Prices come from the server; the browser cannot change them.
- Sale = completed order (channel `pos`) + paid tax invoice + payments; stock leaves the chosen location immediately.
- Only cash can be over-paid (change). 80 mm receipt prints from the browser.
- Locations are per company: the ANA Shop store serves ANA Shop only; ANA Food sells from the shared warehouse via orders.
- [Asumsi] Walk-in sales may take stock reserved for B2B orders.

## Web store notes

- `/store`: trade customers apply (`/store/register`), staff approve under Customers → Web logins, then they order from the catalogue. Separate `customer` guard; every query is scoped to the signed-in customer.
- Applications never attach to an existing customer record (email or ABN match is refused): staff link those by hand. New customers start with status "on hold", so their orders need approval until staff set them Active.
- The browser sends only item, unit and quantity. Price, GST, credit and approval are decided on the server (same `SalesOrderService` as staff orders, channel `web`).
- The web store serves one company: `STORE_COMPANY` (default `FOOD`).
- Not built: ABN document upload, minimum order, delivery fee, password reset for customers, email on approval. [Asumsi] Staff tell customers by phone/email for now.
