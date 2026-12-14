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
        'name' => env('SEED_ADMIN_NAME', 'Administrator'),
        'email' => env('SEED_ADMIN_EMAIL'),
        'password' => env('SEED_ADMIN_PASSWORD'),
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
