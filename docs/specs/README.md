# Spesifikasi sistem: keputusan & roadmap

Dokumen kerja untuk review sebelum coding. Label layar ditulis dalam English sesuai aplikasi.

## Perusahaan

| Perusahaan | Model | Kanal penjualan |
|---|---|---|
| ANA Food | Distributor (B2B) ke toko & wholesaler | Admin + portal B2B `/ana-food` |
| ANA Shop | Retail kelontong (B2C) | Kasir toko + online `/ana-shop` |
| ANA Furniture | Retail furniture (B2C), ready stock & pre-order | Kasir showroom + online `/ana-furniture` |

Rusli Distributions Pty Ltd hanya induk: branding dan landing page, tidak bertransaksi.

## Keputusan yang sudah disepakati

- Online shop dan kasir dibangun sendiri.
- Pembayaran: bank transfer (dikonfirmasi admin) dan Square (kartu). Square bisa satu akun dengan lokasi per perusahaan, atau akun terpisah per perusahaan; sistem mendukung keduanya. Mulai dengan akun sandbox.
- Satu gudang bersama dengan WMS sederhana. Stok tetap tercatat milik perusahaan masing-masing.
- Lokasi fisik: Gudang Bersama, satu toko ANA Shop, satu showroom ANA Furniture. Toko dan showroom punya stok sendiri yang diisi dari gudang.
- Batch & tanggal kedaluwarsa dilacak untuk ANA Food dan ANA Shop.
- Pembelian fleksibel: lokal (AUD) atau impor (mata uang asing, kurs, biaya impor masuk HPP).
- Label barcode dan harga lewat template PDF fleksibel: printer kantor biasa dengan kertas stiker A4, atau printer label apa pun. Harga utama di label rak (ANA Shop) dan price tag (ANA Furniture). Cetak langsung ke printer label (ZPL) menyusul kalau nanti membeli printer label.
- Belum ada data produk, supplier, atau pelanggan: input dibuat cepat, plus template Excel/CSV dan stock opname awal.
- Tidak ada transaksi antar perusahaan.
- GST fleksibel: on/off per perusahaan, kode pajak per produk (GST 10% / GST-free), harga bisa diinput termasuk atau belum termasuk GST.
- Pengiriman: kurir sendiri dan ambil di toko.
- Akuntansi & laporan keuangan dibangun di Fase 5, tapi datanya disiapkan sejak Fase 1 (HPP di setiap mutasi stok, GST per baris, nomor dokumen berurutan).
- Satu domain:

  | Path | Isi |
  |---|---|
  | `/` | Landing page Rusli Distributions |
  | `/ana-shop`, `/ana-food`, `/ana-furniture` | Toko online, tema berbeda per toko |
  | `/admin-panel` | Backoffice (staf) |

- Satu akun pelanggan untuk tiga toko; alamat dan riwayat order tetap per toko.

## Roadmap

| Fase | Isi |
|---|---|
| 1 | Data master, WMS sederhana, pembelian ([phase-1.md](phase-1.md)) |
| 2 | B2B ANA Food: level harga & harga khusus, tempo & limit kredit, salesman, sales order → picking → kirim → invoice → pembayaran, trip pengiriman dengan bukti terima ([phase-2.md](phase-2.md), draf) |
| 3 | Kasir ANA Shop & ANA Furniture + Square, DP dan pre-order furniture |
| 4 | Toko online 3 tema, akun pelanggan, ongkir per zona kode pos, slot pengiriman, ambil di toko. Usulan: katalog `/ana-food` publik, harga & order hanya untuk pelanggan grosir yang disetujui |
| 5 | Akuntansi & laporan keuangan, termasuk laporan GST (BAS) |

## Standar UI/UX (berlaku untuk semua fase)

**Mobile: `renderMobileCard`, tanpa tabel.** Di HP dan tablet portrait (lebar di bawah 1024px), semua daftar ditampilkan sebagai kartu lewat satu komponen standar `renderMobileCard`. Tidak ada tabel/datatable dan tidak ada scroll ke samping. Di layar 1024px ke atas, daftar memakai tabel biasa dengan sort dan filter.

Anatomi kartu:

```
┌───────────────────────────────────────────┐
│ [foto]  Judul                     [Status] │
│         Kode · Perusahaan                  │
│         Info penting 1 · Info penting 2    │
│                                  Qty/Total │
│ [Aksi utama]                           ⋯  │
└───────────────────────────────────────────┘
```

- Ketuk kartu untuk membuka detail.
- Maksimal satu aksi utama yang terlihat; aksi lain di menu `⋯` (bottom sheet).
- Angka penting (qty, total) rata kanan dan tebal. Warna status sama di seluruh aplikasi.
- Daftar yang dimuat dinamis (Load more, hasil scan) memakai markup yang sama, jadi tampilannya tidak berbeda.
- Di bagian atas: kolom cari + chip filter. Filter lengkap di bottom sheet. Pakai "Load more", bukan nomor halaman.
- Form dengan banyak baris (PO, penerimaan, transfer, opname): baris barang juga berupa kartu dengan stepper qty. Tambah barang lewat cari atau scan. Total dan tombol Save menempel di bawah layar.
- Tombol dan area sentuh minimal 44px. Setiap aksi memberi umpan balik lewat iOS alert (sudah ada).
- Halaman yang sudah ada (Users, Roles, Companies, Activity log) ikut distandarkan ke `renderMobileCard`.

Implementasi (Blade, `resources/views/components`):

| Komponen | Fungsi |
|---|---|
| `<x-mobile-card>` | `renderMobileCard`: judul, subjudul, status, info, angka kanan, `media`, `actions`, menu `more` (⋯) |
| `<x-card-list>` | Wadah kartu di bawah 1024px, tombol Load more dari paginator |
| `<x-action-sheet>` | Bottom sheet gaya iOS untuk aksi lain (⋯) |
| `<x-filter-sheet>` | Cari + chip filter + filter lengkap di bottom sheet; satu baris filter di desktop |
| `<x-status>` | Warna status yang sama di seluruh aplikasi |
| `<x-permission-chip>` | Izin sebagai chip 44px (Roles, form user), pengganti tabel matriks |
