<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Initial admin account
    |--------------------------------------------------------------------------
    |
    | Used by InitialAdminSeeder. If the email is empty, no account is created.
    | If the password is empty, a random one is generated and shown once.
    |
    */
    'seed_admin' => [
        'name' => env('SEED_ADMIN_NAME', 'Administrator'),
        'email' => env('SEED_ADMIN_EMAIL'),
        'password' => env('SEED_ADMIN_PASSWORD'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Security
    |--------------------------------------------------------------------------
    |
    | csp: send a Content-Security-Policy header. On automatically in production; turn it
    | off when using the Vite dev server (CSP_ENABLED=false).
    |
    */
    'security' => [
        'csp' => (bool) env('CSP_ENABLED', env('APP_ENV') === 'production'),
    ],
];
