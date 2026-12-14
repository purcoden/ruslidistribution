<?php

/*
|--------------------------------------------------------------------------
| Matriks hak akses bawaan
|--------------------------------------------------------------------------
|
| Dipakai RolePermissionSeeder untuk membuat izin dan role di setiap perusahaan.
| Setelah di-seed, hak akses disimpan di database dan bisa diubah per perusahaan
| lewat layar Role & Permission.
|
| Nama izin: "{modul}.{aksi}". Aksi: view, create, update, delete, approve, export.
| Singkatan di matriks: v c u d a e.
|
*/

return [
    'actions' => [
        'v' => 'view',
        'c' => 'create',
        'u' => 'update',
        'd' => 'delete',
        'a' => 'approve',
        'e' => 'export',
    ],

    // modul => [label, aksi yang tersedia]
    'modules' => [
        'dashboard' => ['Dashboard & Analytics', 've'],
        'customers' => ['Customer & PIC', 'vcude'],
        'pipeline' => ['Leads & Pipeline', 'vcude'],
        'lead_inbox' => ['Inbox Lead', 'vcude'],
        'rate_inquiries' => ['Rate Inquiry', 'vcude'],
        'quotations' => ['Quotation', 'vcudae'],
        'visits' => ['Kunjungan Lapangan', 'vcudae'],
        'campaigns' => ['Campaign & Blast', 'vcudae'],
        'wa_inbox' => ['WhatsApp Inbox', 'vce'],
        'wa_numbers' => ['Nomor WhatsApp', 'vcud'],
        'tasks' => ['Follow-up & Task', 'vcud'],
        'targets' => ['Target & KPI', 'vcuda'],
        'messenger' => ['Messenger (Pengantaran)', 'vcudae'],
        'tickets' => ['Tiket IT', 'vcudae'],
        'recruitment' => ['Rekrutmen (HRD)', 'vcude'],
        'win_loss' => ['Analisis Win/Loss', 've'],
        'retention' => ['Customer Retention', 'vcu'],
        'documents' => ['Dokumen Customer', 'vcde'],
        'imports' => ['Import & Duplikat', 'vcae'],
        'reports' => ['Laporan', 've'],
        'users' => ['Pengguna & Role', 'vcud'],
        'settings' => ['Pengaturan', 'vu'],
        'notifications' => ['Notifikasi', 'vu'],
        'audit_logs' => ['Audit Log', 've'],
        'companies' => ['Perusahaan & Cabang', 'vcud'],
    ],

    // role => [modul => singkatan aksi]
    'roles' => [
        'admin_group' => [
            'dashboard' => 've', 'customers' => 'vcude', 'pipeline' => 'vcude', 'lead_inbox' => 'vcude',
            'rate_inquiries' => 'vcude', 'quotations' => 'vcudae', 'visits' => 'vcudae', 'campaigns' => 'vcudae', 'messenger' => 'vcudae', 'tickets' => 'vcdae', 'recruitment' => 'vcude',
            'wa_inbox' => 'vce', 'wa_numbers' => 'vcud', 'tasks' => 'vcud', 'targets' => 'vcuda', 'win_loss' => 've',
            'retention' => 'vcu', 'documents' => 'vcde', 'imports' => 'vcae', 'reports' => 've', 'users' => 'vcud',
            'settings' => 'vu', 'notifications' => 'vu', 'audit_logs' => 've', 'companies' => 'vcud',
        ],
        'direksi' => [
            'dashboard' => 've', 'customers' => 'v', 'pipeline' => 'v', 'lead_inbox' => 'v', 'rate_inquiries' => 'v',
            'quotations' => 'v', 'visits' => 'v', 'campaigns' => 'v', 'messenger' => 'v', 'tickets' => 'vce', 'wa_inbox' => 'v', 'wa_numbers' => 'v',
            'tasks' => 'v', 'targets' => 'v', 'win_loss' => 've', 'retention' => 'v', 'documents' => 'v',
            'imports' => 'v', 'reports' => 've', 'users' => 'v', 'settings' => 'v', 'notifications' => 'v',
            'audit_logs' => 'v', 'companies' => 'v',
        ],
        'manager' => [
            'dashboard' => 've', 'customers' => 'vcude', 'pipeline' => 'vcude', 'lead_inbox' => 'vcude',
            'rate_inquiries' => 'vcude', 'quotations' => 'vcudae', 'visits' => 'vcudae', 'campaigns' => 'vcudae', 'messenger' => 'vcudae', 'tickets' => 'vc',
            'wa_inbox' => 'vce', 'wa_numbers' => 'vu', 'tasks' => 'vcud', 'targets' => 'vcuda', 'win_loss' => 've',
            'retention' => 'vcu', 'documents' => 'vcde', 'imports' => 'vcae', 'reports' => 've', 'users' => 'v',
            'settings' => 'v', 'notifications' => 'v', 'audit_logs' => 'v', 'companies' => 'v',
        ],
        'supervisor' => [
            'dashboard' => 've', 'customers' => 'vcue', 'pipeline' => 'vcue', 'lead_inbox' => 'vcue',
            'rate_inquiries' => 'vcue', 'quotations' => 'vcue', 'visits' => 'vcuae', 'campaigns' => 'vcua', 'messenger' => 'vcuae', 'tickets' => 'vc',
            'wa_inbox' => 'vc', 'wa_numbers' => 'v', 'tasks' => 'vcud', 'targets' => 'v', 'win_loss' => 've',
            'retention' => 'vcu', 'documents' => 'vc', 'imports' => 'v', 'reports' => 've', 'notifications' => 'v',
        ],
        'sales' => [
            'dashboard' => 'v', 'customers' => 'vcu', 'pipeline' => 'vcu', 'lead_inbox' => 'v', 'rate_inquiries' => 'vcu',
            'quotations' => 'vcu', 'visits' => 'vcu', 'campaigns' => 'vc', 'messenger' => 'vc', 'tickets' => 'vc', 'wa_inbox' => 'vc', 'wa_numbers' => 'vu',
            'tasks' => 'vcu', 'targets' => 'v', 'retention' => 'vu', 'documents' => 'vc', 'reports' => 'v',
            'notifications' => 'v',
        ],
    ],

    // Role kustom bawaan per perusahaan: nama => [label, cakupan data, izin]. Dibuat seeder dan migrasi bila belum ada.
    'custom_roles' => [
        'custom_messenger' => ['Messenger', 'own', ['messenger.view', 'messenger.update', 'tickets.view', 'tickets.create', 'notifications.view']],
        'custom_leader_messenger' => ['Leader Messenger', 'branch', ['messenger.view', 'messenger.create', 'messenger.update', 'messenger.delete', 'messenger.approve', 'messenger.export', 'tickets.view', 'tickets.create', 'notifications.view']],
        'custom_akunting' => ['Akunting', 'branch', ['messenger.view', 'messenger.create', 'messenger.approve', 'tickets.view', 'tickets.create', 'notifications.view']],
        'custom_finance' => ['Finance', 'branch', ['messenger.view', 'messenger.create', 'messenger.approve', 'tickets.view', 'tickets.create', 'notifications.view']],
        'custom_hrd' => ['HRD', 'branch', ['messenger.view', 'messenger.create', 'messenger.approve', 'tickets.view', 'tickets.create', 'tickets.export', 'recruitment.view', 'recruitment.create', 'recruitment.update', 'recruitment.delete', 'recruitment.export', 'notifications.view']],
        'custom_ga' => ['General Affair (GA)', 'branch', ['messenger.view', 'messenger.create', 'messenger.approve', 'tickets.view', 'tickets.create', 'tickets.export', 'notifications.view']],
        'custom_it_staff' => ['Staff IT', 'branch', ['tickets.view', 'tickets.create', 'tickets.update', 'notifications.view']],
        'custom_it_leader' => ['Leader IT', 'branch', ['tickets.view', 'tickets.create', 'tickets.update', 'tickets.approve', 'tickets.delete', 'tickets.export', 'notifications.view']],
    ],
];
