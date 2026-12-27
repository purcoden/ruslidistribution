<?php

use App\Http\Controllers\LandingController;
use App\Http\Controllers\LegacyRedirectController;
use App\Modules\Store\Http\Controllers\UnsubscribeController;
use Illuminate\Support\Facades\Route;

// Public pages run without a session, cookies or CSRF token: visits by people and bots leave nothing behind.
Route::get('/', LandingController::class)->name('home');

// From the link in an email. Opening it only asks; mail scanners open links too. Mail apps post to it directly.
Route::middleware(['signed:relative', 'throttle:30,1'])->group(function () {
    Route::get('/email/unsubscribe/{account}', [UnsubscribeController::class, 'show'])->whereNumber('account')->name('emails.unsubscribe');
    Route::post('/email/unsubscribe/{account}', [UnsubscribeController::class, 'store'])->whereNumber('account');
});

// Staff pages moved to /admin-panel. Bookmarks, notification links and reset emails sent before the move keep working.
Route::get('{path}', LegacyRedirectController::class)
    ->where('path', '(login|dashboard|users|roles|companies|activity|notifications|account|forgot-password|reset-password|two-factor-challenge)(/.*)?');
