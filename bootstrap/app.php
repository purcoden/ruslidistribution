<?php

use App\Http\Middleware\ActionDialogResponse;
use App\Http\Middleware\EnforceSessionAge;
use App\Http\Middleware\EnsureCompanyContext;
use App\Http\Middleware\RecordActivity;
use App\Http\Middleware\SecurityHeaders;
use App\Modules\Store\Http\Middleware\StoreContext;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::middleware('public')->group(base_path('routes/public.php'));
            Route::group([], base_path('routes/store.php'));
            Route::group([], base_path('routes/retail.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'company' => EnsureCompanyContext::class,
            'store.company' => StoreContext::class,
        ]);

        // Public pages (routes/public.php): security headers only, no session.
        $middleware->group('public', [SecurityHeaders::class]);

        $middleware->web(append: [SecurityHeaders::class, ActionDialogResponse::class, EnforceSessionAge::class, RecordActivity::class]);
        $middleware->authenticateSessions();
        $middleware->redirectUsersTo(fn (Request $request) => match (true) {
            $request->is(config('store.path'), config('store.path').'/*') => route('store.app'),
            $request->is(config('store.furniture.path'), config('store.furniture.path').'/*') => route('furniture.app'),
            $request->is(config('store.grocery.path'), config('store.grocery.path').'/*') => route('grocery.app'),
            default => route('dashboard'),
        });

        // Behind nginx/a load balancer: set TRUSTED_PROXIES (comma-separated IPs, or * if the proxy address isn't fixed).
        if ($proxies = env('TRUSTED_PROXIES')) {
            $middleware->trustProxies(at: $proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }

        // The current company must be set before route model binding runs.
        // Otherwise binding runs first and every company-owned model 404s.
        $middleware->appendToPriorityList(after: AuthenticatesRequests::class, append: EnsureCompanyContext::class);

        // Must wrap auth: an expired session (redirect to login) also needs a JSON answer for the dialog.
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: ActionDialogResponse::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Payment keys a form was sent with never end up in the session.
        $exceptions->dontFlash(['access_token', 'client_secret']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
