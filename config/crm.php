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

    // Password of the demo customers of OrderProgressSeeder (local only). Empty: a random one, shown after seeding.
    'demo_password' => env('SEED_DEMO_PASSWORD'),

    /*
    |--------------------------------------------------------------------------
    | Activity log and notifications
    |--------------------------------------------------------------------------
    |
    | How long to keep history. Pruned daily by the scheduler (model:prune and
    | notifications:prune), so the cron entry for schedule:run is required.
    |
    */
    'activity' => [
        'retention_days' => (int) env('ACTIVITY_RETENTION_DAYS', 730),
    ],

    'notifications' => [
        'retention_days' => (int) env('NOTIFICATION_RETENTION_DAYS', 90),
    ],

    /*
    |--------------------------------------------------------------------------
    | Security
    |--------------------------------------------------------------------------
    |
    | csp: send a Content-Security-Policy header. On automatically in production; turn it
    | off when using the Vite dev server (CSP_ENABLED=false).
    | session_max_hours: a sign-in ends after this long even while in use (idle sessions end
    | sooner, after SESSION_LIFETIME minutes). This also caps "Remember me".
    | login: failed attempts allowed before sign-in pauses, per account and per IP address.
    |
    */
    'security' => [
        'csp' => (bool) env('CSP_ENABLED', env('APP_ENV') === 'production'),
        'session_max_hours' => (int) env('SESSION_MAX_HOURS', 12),
        'two_factor_issuer' => env('TWO_FACTOR_ISSUER') ?: 'Rusli Distributions',
        'login' => [
            'per_account' => (int) env('LOGIN_MAX_ATTEMPTS_PER_ACCOUNT', 10),
            'per_account_minutes' => 15,
            'per_ip' => (int) env('LOGIN_MAX_ATTEMPTS_PER_IP', 30),
            'per_ip_minutes' => 10,
        ],
    ],
];
