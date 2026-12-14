<?php

use App\Http\Controllers\DashboardController;
use App\Modules\Account\Http\Controllers\CompanySwitchController;
use App\Modules\Account\Http\Controllers\LoginController;
use App\Modules\Account\Http\Controllers\PasswordController;
use App\Modules\Account\Http\Controllers\PasswordResetController;
use App\Modules\Account\Http\Controllers\SecurityController;
use App\Modules\Account\Http\Controllers\TwoFactorChallengeController;
use App\Modules\Activity\Http\Controllers\ActivityLogController;
use App\Modules\Activity\Http\Controllers\NotificationController;
use App\Modules\Organization\Http\Controllers\CompanyController;
use App\Modules\Organization\Http\Controllers\RoleController;
use App\Modules\Organization\Http\Controllers\UserController;
use App\Modules\Settings\Http\Controllers\CompanySettingsController;
use App\Modules\Settings\Http\Controllers\TaxCodeController;
use Illuminate\Support\Facades\Route;

// Backoffice for staff. Public pages and redirects from the old addresses are in routes/public.php.
Route::prefix('admin-panel')->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('/login', [LoginController::class, 'create'])->name('login');
        Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login')->name('login.store');
        Route::get('/two-factor-challenge', [TwoFactorChallengeController::class, 'create'])->name('two-factor.challenge');
        Route::post('/two-factor-challenge', [TwoFactorChallengeController::class, 'store'])->middleware('throttle:two-factor')->name('two-factor.verify');

        Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
        Route::post('/forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:5,1')->name('password.email');
        Route::get('/reset-password/{token}', [PasswordResetController::class, 'show'])->name('password.reset');
        Route::post('/reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:10,1')->name('password.update');
    });

    Route::middleware(['auth', 'company'])->group(function () {
        Route::redirect('/', '/admin-panel/dashboard');

        Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
        Route::post('/company', [CompanySwitchController::class, 'update'])->name('company.switch');

        Route::get('/dashboard', DashboardController::class)->name('dashboard');

        Route::get('/account/password', [PasswordController::class, 'edit'])->name('account.password.edit');
        Route::put('/account/password', [PasswordController::class, 'update'])->middleware('throttle:10,1')->name('account.password.update');

        Route::get('/account/security', [SecurityController::class, 'show'])->name('account.security');
        Route::middleware('throttle:10,1')->prefix('account/security')->name('account.security.')->group(function () {
            Route::post('/two-factor', [SecurityController::class, 'start'])->name('two-factor.start');
            Route::post('/two-factor/confirm', [SecurityController::class, 'confirm'])->name('two-factor.confirm');
            Route::delete('/two-factor/setup', [SecurityController::class, 'cancel'])->name('two-factor.cancel');
            Route::delete('/two-factor', [SecurityController::class, 'disable'])->name('two-factor.disable');
            Route::post('/recovery-codes', [SecurityController::class, 'regenerateCodes'])->name('recovery-codes');
            Route::delete('/sessions', [SecurityController::class, 'signOutOthers'])->name('sessions.destroy');
        });

        Route::get('/companies', [CompanyController::class, 'index'])->name('companies.index');

        Route::redirect('/settings', '/admin-panel/settings/company')->name('settings');
        Route::prefix('settings')->name('settings.')->group(function () {
            Route::get('/company', [CompanySettingsController::class, 'edit'])->name('company');
            Route::put('/company/details', [CompanySettingsController::class, 'updateDetails'])->name('company.details');
            Route::put('/company/gst', [CompanySettingsController::class, 'updateGst'])->name('company.gst');

            Route::get('/tax-codes', [TaxCodeController::class, 'index'])->name('tax-codes.index');
            Route::get('/tax-codes/create', [TaxCodeController::class, 'create'])->name('tax-codes.create');
            Route::post('/tax-codes', [TaxCodeController::class, 'store'])->name('tax-codes.store');
            Route::get('/tax-codes/{taxCode}/edit', [TaxCodeController::class, 'edit'])->name('tax-codes.edit');
            Route::put('/tax-codes/{taxCode}', [TaxCodeController::class, 'update'])->name('tax-codes.update');
        });

        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::get('/users/{membership}/edit', [UserController::class, 'edit'])->name('users.edit');
        Route::put('/users/{membership}', [UserController::class, 'update'])->name('users.update');
        Route::post('/users/{membership}/reset-password', [UserController::class, 'resetPassword'])->middleware('throttle:10,1')->name('users.reset-password');
        Route::delete('/users/{membership}/two-factor', [UserController::class, 'resetTwoFactor'])->middleware('throttle:10,1')->name('users.two-factor.destroy');

        Route::get('/roles', [RoleController::class, 'index'])->name('roles.index');
        Route::post('/roles', [RoleController::class, 'store'])->name('roles.store');
        Route::put('/roles/{role}', [RoleController::class, 'update'])->name('roles.update');
        Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');

        Route::get('/activity', [ActivityLogController::class, 'index'])->name('activity.index');
        Route::get('/activity/export', [ActivityLogController::class, 'export'])->middleware('throttle:10,1')->name('activity.export');

        Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::get('/notifications/feed', [NotificationController::class, 'feed'])->middleware('throttle:30,1')->name('notifications.feed');
        Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::get('/notifications/{id}/open', [NotificationController::class, 'open'])->whereUuid('id')->name('notifications.open');
    });
});
