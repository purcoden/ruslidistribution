<?php

use App\Http\Middleware\ActionDialogResponse;
use App\Http\Middleware\EnsureCompanyContext;
use App\Http\Middleware\LogActivity;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'company' => EnsureCompanyContext::class,
            'activity' => LogActivity::class,
        ]);

        $middleware->web(append: [SecurityHeaders::class, ActionDialogResponse::class]);
        $middleware->authenticateSessions();

        // Di belakang nginx/load balancer: isi TRUSTED_PROXIES (daftar IP dipisah koma, atau * bila proxy tidak bisa dipastikan).
        if ($proxies = env('TRUSTED_PROXIES')) {
            $middleware->trustProxies(at: $proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }

        // Webhook Meta (bertanda tangan HMAC) dan berhenti-berlangganan satu-klik (RFC 8058) datang tanpa token CSRF.
        $middleware->validateCsrfTokens(except: ['webhooks/*', 'u/*']);

        // Perusahaan aktif harus sudah terpasang sebelum route model binding berjalan.
        // Tanpa ini, binding berjalan lebih dulu dan setiap model milik perusahaan 404.
        $middleware->appendToPriorityList(after: AuthenticatesRequests::class, append: EnsureCompanyContext::class);

        // Harus membungkus auth: sesi kedaluwarsa (redirect ke login) juga perlu dijawab sebagai JSON ke dialog.
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: ActionDialogResponse::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
