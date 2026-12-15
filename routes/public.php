<?php

use App\Http\Controllers\LandingController;
use App\Http\Controllers\LegacyRedirectController;
use Illuminate\Support\Facades\Route;

// Public pages run without a session, cookies or CSRF token: visits by people and bots leave nothing behind.
Route::get('/', LandingController::class)->name('home');

// Staff pages moved to /admin-panel. Bookmarks, notification links and reset emails sent before the move keep working.
Route::get('{path}', LegacyRedirectController::class)
    ->where('path', '(login|dashboard|users|roles|companies|activity|notifications|account|forgot-password|reset-password|two-factor-challenge)(/.*)?');
