<?php

return [
    /*
    | Nama rute => keterangan aksi yang tampil di Log Aktivitas. Rute yang tidak terdaftar
    | tetap dicatat dengan nama rutenya.
    */
    'labels' => [
        'logout' => 'Keluar dari sistem',
        'company.switch' => 'Pindah perusahaan',
        'account.password.update' => 'Ganti kata sandi sendiri',

        'customers.store' => 'Menambah customer', 'customers.update' => 'Mengubah customer', 'customers.destroy' => 'Menghapus customer',
        'customers.contacts.store' => 'Menambah PIC', 'customers.contacts.update' => 'Mengubah PIC', 'customers.contacts.destroy' => 'Menghapus PIC',
        'customers.interactions.store' => 'Mencatat interaksi',
        'customers.import.store' => 'Import customer', 'customers.duplicates.resolve' => 'Memutuskan duplikat',
        'opportunities.store' => 'Membuat opportunity', 'opportunities.update' => 'Mengubah opportunity', 'opportunities.transition' => 'Memindah tahap pipeline',
        'leads.assign' => 'Menugaskan lead', 'leads.assign-all' => 'Menugaskan semua lead',
        'tasks.store' => 'Membuat task', 'tasks.toggle' => 'Menyelesaikan/membuka task',

        'visits.store' => 'Menjadwalkan kunjungan', 'visits.approval' => 'Keputusan jadwal kunjungan', 'visits.review' => 'Review kunjungan',
        'visits.check-in.store' => 'Check-in kunjungan', 'visits.check-out.store' => 'Check-out kunjungan',
        'visits.photo' => 'Melihat foto check-in',
        'corrections.store' => 'Mengajukan lokasi customer', 'corrections.update' => 'Keputusan lokasi customer',

        'rate-inquiries.store' => 'Membuat rate inquiry', 'rate-inquiries.answer' => 'Menjawab rate inquiry', 'rate-inquiries.close' => 'Menutup rate inquiry',
        'quotations.store' => 'Membuat quotation', 'quotations.update' => 'Mengubah quotation', 'quotations.destroy' => 'Menghapus quotation',
        'quotations.submit' => 'Mengajukan quotation', 'quotations.approval' => 'Keputusan approval quotation', 'quotations.send' => 'Menandai quotation terkirim',
        'quotations.decision' => 'Keputusan customer atas quotation', 'quotations.revise' => 'Membuat revisi quotation', 'quotations.email' => 'Mengirim quotation lewat email',
        'quotations.template.store' => 'Menyimpan template quotation', 'quotations.template.destroy' => 'Menghapus template quotation',
        'quotations.pdf' => 'Mengunduh PDF quotation',

        'campaigns.store' => 'Membuat campaign', 'campaigns.update' => 'Mengubah campaign', 'campaigns.destroy' => 'Menghapus campaign',
        'campaigns.schedule' => 'Menjadwalkan campaign', 'campaigns.approval' => 'Keputusan approval campaign', 'campaigns.pause' => 'Menjeda campaign',
        'campaigns.resume' => 'Melanjutkan campaign', 'campaigns.cancel' => 'Membatalkan campaign', 'campaigns.retry' => 'Kirim ulang campaign',
        'campaigns.test' => 'Kirim email tes campaign', 'campaigns.recipients.replied' => 'Menandai penerima membalas',
        'wa-numbers.store' => 'Menambah nomor WhatsApp', 'wa-numbers.toggle' => 'Aktif/nonaktif nomor WhatsApp', 'wa-inbox.handle' => 'Menangani balasan WhatsApp',

        'targets.update' => 'Mengubah target', 'retention.task' => 'Membuat task retensi',
        'reports.export' => 'Mengunduh laporan Excel',
        'messenger.report.export' => 'Mengunduh laporan Messenger (Excel)', 'messenger.report.pdf' => 'Mengunduh laporan Messenger (PDF)',
        'tickets.report.export' => 'Mengunduh laporan Tiket IT (Excel)', 'tickets.report.pdf' => 'Mengunduh laporan Tiket IT (PDF)',

        'documents.store' => 'Mengunggah dokumen', 'documents.destroy' => 'Menghapus dokumen', 'documents.download' => 'Mengunduh dokumen',
        'users.store' => 'Menambah pengguna', 'users.update' => 'Mengubah pengguna', 'users.reset-password' => 'Mereset kata sandi pengguna',
        'roles.update' => 'Mengubah izin role', 'roles.reset' => 'Mengembalikan izin role ke bawaan',
        'audit.export' => 'Mengekspor audit log', 'activity.export' => 'Mengekspor log aktivitas',
        'notifications.read-all' => 'Menandai semua notifikasi dibaca',
    ],

    // Permintaan GET yang tetap dicatat karena menyentuh data sensitif atau membuat berkas.
    'audited_gets' => [
        'documents.download', 'visits.photo', 'quotations.pdf', 'reports.export', 'audit.export', 'activity.export', 'messenger.report.export', 'messenger.report.pdf', 'tickets.report.export', 'tickets.report.pdf',
    ],

    // Aksi tulis yang terlalu bising / tidak bermakna sebagai aktivitas.
    'ignore' => ['notifications.read', 'notifications.summary'],

    // Nilai kolom yang tidak pernah dicatat, bahkan namanya diganti "[disembunyikan]".
    'sensitive_fields' => ['password', 'password_confirmation', 'current_password', '_token', '_method', 'token'],

    'retention_days' => 365,
];
