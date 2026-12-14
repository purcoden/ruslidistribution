# Kesesuaian tampilan dengan mockup

Diperiksa terhadap file mockup (`Mockup ERP BINAGROUP`, 27 layar). **Sesuai** = struktur, isi, dan gaya mengikuti mockup
dan sudah diperiksa di browser. **Sebagian** = fungsi ada tetapi tata letak/isinya belum sama. **Belum** = fitur pada
mockup belum dibangun.

## Sesuai

| Layar mockup | Catatan |
|---|---|
| Sidebar (14 menu, badge kuning, pemilih perusahaan, "Cabang aktif") | Badge dihitung nyata (duplikat, lead belum ditugaskan, rate inquiry, approval, kunjungan, WA, task). Halaman tambahan (Dokumen, Win/Loss, Retensi, Laporan, Pengguna, Nomor WhatsApp, Aktivitas) masuk sebagai tab di dalam menu yang sesuai. |
| Tab bar mobile (pil melayang + tombol GPS Check-in) | Tombol tengah langsung membuka check-in bila ada kunjungan siap hari ini. |
| Dashboard desktop | 5 kartu KPI, perbandingan perusahaan (bila akun punya >1 perusahaan), kunjungan per hari, pipeline per tahap, performa campaign, antrean "Menunggu persetujuan Anda" (Setujui/Tinjau), kinerja sales, peringatan integritas GPS. Header punya pemilih Periode, Cabang (menyaring semua angka), dan Perusahaan. |
| Beranda mobile | Header hijau, target minggu ini, aksi cepat, agenda hari ini, balasan WhatsApp. |
| Leads & Pipeline desktop | Filter (cari/cabang/sales/layanan/tier), Kanban + Tabel, petunjuk aturan tahap, badge kartu, tombol + Tambah. |
| PDF Quotation (3 perusahaan) | Palet BGT hijau, BNX merah-biru, TTL merah-biru; kop, Kepada/Dari, tabel, total. |

## Status

Semua layar pada mockup sudah dibangun dan tidak ada lagi poin terbuka dari daftar kesesuaian sebelumnya.

Beberapa batasan yang disengaja:

- Kesehatan domain pengirim memeriksa SPF, DKIM, DMARC, dan MX lewat DNS dari server. DKIM hanya bisa diperiksa bila `CRM_DKIM_SELECTOR` diisi; bila DNS tidak terjangkau statusnya "tidak diketahui".
- Quotation dokumen Rupiah mendukung hingga tiga mata uang asing sekaligus (satu utama, dua tambahan), masing-masing dengan kurs sendiri.
- Draf laporan kunjungan tersimpan di perangkat bersama lampirannya (maksimal 3 berkas), dan check-out tanpa sinyal mengirim teks serta lampiran otomatis saat online.

## Dialog aksi

Semua formulir non-GET di halaman aplikasi melewati dialog bergaya iOS: konfirmasi, loading, lalu hasil berhasil/gagal. Check-in/out dan pemindahan kartu pipeline memakai dialog yang sama.

## Messenger (di luar mockup)


### Tiket IT (helpdesk)

Seluruh karyawan bisa mengajukan tiket kendala (PC/laptop, jaringan, email, sistem, printer/perangkat, akun, lainnya) beserta prioritas, lokasi, dan nomor kontak, lalu memantau progresnya. Staf IT menerima tiket (notifikasi lonceng), mengambil atau ditugaskan Leader IT, menekan Mulai pengerjaan dan Selesai pengerjaan sehingga durasi kerja terhitung; bila ada kendala, staf IT mengisi alasan dan durasi kerja dijeda (waktu terkendala dihitung terpisah) sampai dilanjutkan. Laporan lengkap (ringkasan, per staf IT, per kategori, per prioritas, per cabang, daftar kendala, rincian tiket) dapat ditarik Leader IT, HRD, GA, admin, dan direksi dalam PDF (kop + logo) dan Excel (kop tanpa logo). Karyawan biasa hanya melihat tiketnya sendiri. Pemohon bisa melampirkan foto/screenshot/PDF (maksimal 3 berkas, 5 MB), berkomentar dua arah dengan tim IT (juga dengan lampiran), dan membuka kembali tiket yang sudah selesai dalam 7 hari. Setiap tiket punya target SLA menurut prioritas (`config/tickets.php`) dengan lencana "Melewati SLA" dan ukuran kepatuhannya di laporan. Leader IT bisa mengalihkan tiket yang sedang dikerjakan atau terkendala ke staf lain; durasi kerja dan waktu terkendala sampai saat itu tetap terhitung.

Tim IT dikecualikan dari pembatasan per perusahaan: staf dan leader IT yang terdaftar di satu perusahaan tetap menerima, melihat, dan mengerjakan tiket dari seluruh perusahaan grup dalam satu dashboard (dan satu layar HP), termasuk notifikasinya. Pengirim tiket tidak memilih perusahaan sama sekali: tiket otomatis masuk ke perusahaan dan cabang pemohon, sedangkan penugasan kunjungan cukup memilih cabang tujuan (daftar cabang seluruh grup) dan perusahaan tiket mengikuti cabang itu. Laporan per perusahaan memakai kop dan logo perusahaan itu; pilihan "Semua perusahaan" menghasilkan laporan gabungan berkop Bina Group dengan logo semua perusahaan. Satu karyawan juga bisa langsung didaftarkan ke beberapa perusahaan dari form Karyawan.

### Format unduhan

Tidak ada lagi unduhan CSV: semua laporan (Laporan, Audit log, Log aktivitas, Messenger, Tiket IT) berupa Excel (.xlsx) dengan kop perusahaan tanpa logo; laporan Messenger dan Tiket IT juga tersedia PDF dengan kop dan logo perusahaan.

Modul pengantaran dokumen dan urusan luar kantor: permintaan (sales/finance/dokumen), penugasan fleksibel, layar HP messenger dengan checkpoint Tiba, Selesai/Gagal, dan Kembali ke kantor (lokasi wajib, foto opsional dan hanya dari kamera), bukti per tujuan (nama penerima, foto, tanda tangan, sesuai pilihan tiap tugas), jadwal ulang, dan laporan lengkap dengan unduhan PDF (berkop + logo) dan Excel (berkop tanpa logo). Checkpoint tanpa sinyal disimpan di perangkat lalu dikirim otomatis. Checkpoint Kembali ke kantor, foto opsional, dan pengiriman offline juga berlaku untuk kunjungan sales.
