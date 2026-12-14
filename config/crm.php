<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Akun admin awal
    |--------------------------------------------------------------------------
    |
    | Dipakai InitialAdminSeeder. Bila email kosong, seeder tidak membuat akun.
    | Bila kata sandi kosong, kata sandi acak dibuat dan ditampilkan sekali.
    |
    */
    'seed_admin' => [
        'name' => env('SEED_ADMIN_NAME', 'Admin Group'),
        'email' => env('SEED_ADMIN_EMAIL'),
        'password' => env('SEED_ADMIN_PASSWORD'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Pipeline
    |--------------------------------------------------------------------------
    |
    | system_driven_stages: tahap yang hanya boleh diisi oleh modul lain (misalnya
    | Quotation Sent oleh modul Quotation di Fase 3). Selama kosong, tahap boleh
    | dipindah manual.
    |
    */
    'pipeline' => [
        'system_driven_stages' => [],
        'quotation_followup_days' => 3,
        'lead_sla_hours' => 4,
    ],

    /*
    |--------------------------------------------------------------------------
    | Kunjungan lapangan
    |--------------------------------------------------------------------------
    |
    | radius_m: jarak maksimal dari titik customer untuk check-in (server yang menghitung).
    | Temuan di bawah ini tidak memblokir, tetapi memasukkan kunjungan ke antrean review.
    |
    */
    'visits' => [
        'radius_m' => (int) env('VISIT_RADIUS_M', 150),
        'max_accuracy_m' => 100,
        'max_clock_skew_seconds' => 120,
        'max_photo_age_minutes' => 10,
        'max_speed_kmh' => 150,
        'min_duration_minutes' => 5,
        'followup_days' => 2,
        'photo_max_kb' => 8192,
        'photo_max_edge_px' => 1280,
        'watermark_fonts' => [
            '/usr/share/fonts/truetype/dejavu/DejaVuSansMono.ttf',
            '/usr/share/fonts/dejavu/DejaVuSansMono.ttf',
            '/usr/share/fonts/TTF/DejaVuSansMono.ttf',
            '/usr/share/fonts/truetype/liberation/LiberationMono-Regular.ttf',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Quotation
    |--------------------------------------------------------------------------
    |
    | Margin di bawah companies.min_margin_pct membutuhkan approval Manager/Admin.
    |
    */
    'quotation' => [
        'validity_days' => 14,
        'default_tax_rate' => 11,
        'default_terms' => "1. Harga belum termasuk biaya di luar yang tercantum, kecuali dinyatakan lain.\n2. Pembayaran sesuai kesepakatan tertulis.\n3. Penawaran berlaku sampai tanggal yang tertera dan dapat berubah mengikuti tarif pelayar/maskapai.",
    ],

    /*
    |--------------------------------------------------------------------------
    | Campaign
    |--------------------------------------------------------------------------
    |
    | daily_cap: batas kirim per sales per hari per kanal (ubah di sini bila perlu lebih banyak;
    | untuk WhatsApp patuhi juga batas tier nomor dari Meta). batch_per_minute: jumlah pesan yang
    | dilepas ke antrean tiap menit. Pengiriman hanya di dalam jendela waktu send_window (zona app).
    |
    */
    /*
    |--------------------------------------------------------------------------
    | Rate Inquiry
    |--------------------------------------------------------------------------
    | sla_hours: batas waktu tim pricing menjawab permintaan harga (jam kalender).
    */
    'rate_inquiry' => [
        'sla_hours' => (int) env('RATE_INQUIRY_SLA_HOURS', 4),
    ],

    'campaign' => [
        'daily_cap' => ['email' => 500, 'whatsapp' => 100],
        'batch_per_minute' => 30,
        'send_window' => ['07:00', '20:00'],
        'max_audience' => 5000,
        'reply_window_days' => 7,
        'dkim_selector' => env('CRM_DKIM_SELECTOR'),
        'stop_keywords' => ['stop', 'berhenti', 'unsubscribe', 'batal langganan'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Retensi customer
    |--------------------------------------------------------------------------
    */
    'retention' => [
        'contract_days' => 60,
        'dormant_days' => 90,
    ],

    /*
    |--------------------------------------------------------------------------
    | Keamanan
    |--------------------------------------------------------------------------
    |
    | csp: kirim Content-Security-Policy. Aktif otomatis di produksi; matikan saat memakai
    | server dev Vite (CSP_ENABLED=false).
    |
    */
    'security' => [
        'csp' => (bool) env('CSP_ENABLED', env('APP_ENV') === 'production'),
    ],
];
