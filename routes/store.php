<?php

use App\Modules\Sales\Http\Controllers\CounterPaymentController;
use App\Modules\Store\Http\Controllers\Api\AccountController;
use App\Modules\Store\Http\Controllers\Api\AuthController;
use App\Modules\Store\Http\Controllers\Api\CartController;
use App\Modules\Store\Http\Controllers\Api\ContentController;
use App\Modules\Store\Http\Controllers\Api\EnquiryController;
use App\Modules\Store\Http\Controllers\Api\ReferralController;
use App\Modules\Store\Http\Controllers\Api\RefundController;
use App\Modules\Store\Http\Controllers\Api\SessionController;
use App\Modules\Store\Http\Controllers\Api\StaffController;
use App\Modules\Store\Http\Controllers\StorefrontController;
use Illuminate\Support\Facades\Route;

// The ANA Foods web store: a React app at /ana-food (config store.path) and its JSON API at /ana-food/api.
// Trade customers use their own guard; staff signed in to the admin panel get the cashier screen.
$path = trim(config('store.path'), '/');

Route::prefix($path)->name('store.')->middleware(['web', 'store.company'])->group(function () use ($path) {
    Route::get('/', StorefrontController::class)->name('app');
    Route::get('/staff', [StorefrontController::class, 'staff'])->middleware('auth')->name('staff');
    // Old Blade store links.
    Route::redirect('/login', "/{$path}#account", 301)->name('legacy.login');
    Route::redirect('/register', "/{$path}#account", 301)->name('legacy.register');
    Route::redirect('/orders', "/{$path}#orders", 301)->name('legacy.orders');

    Route::prefix('api')->name('api.')->group(function () {
        Route::get('/session', [SessionController::class, 'show'])->name('session');
        Route::get('/catalog', [SessionController::class, 'catalog'])->middleware('throttle:120,1,catalog-')->name('catalog');
        Route::get('/articles', [ContentController::class, 'articles'])->middleware('throttle:120,1,articles-')->name('articles');
        Route::get('/articles/{slug}', [ContentController::class, 'article'])->middleware('throttle:120,1,articles-show-')->where('slug', '[a-z0-9-]+')->name('articles.show');

        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('login');
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
        Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,10,register-')->name('register');
        Route::post('/password/forgot', [AuthController::class, 'forgot'])->middleware('throttle:5,10,password-forgot-')->name('password.forgot');
        Route::post('/enquiry', EnquiryController::class)->middleware('throttle:5,10,enquiry-')->name('enquiry');
        Route::post('/password/reset', [AuthController::class, 'reset'])->middleware('throttle:10,10,password-reset-')->name('password.reset');

        Route::middleware('store.company:auth')->group(function () {
            Route::patch('/account', [AccountController::class, 'update'])->name('account.update');
            Route::put('/account/news', [AccountController::class, 'news'])->middleware('throttle:20,10,account-news-')->name('account.news');
            Route::put('/account/password', [AccountController::class, 'password'])->middleware('throttle:10,10,account-password-')->name('account.password');
            Route::post('/account/addresses', [AccountController::class, 'addAddress'])->middleware('throttle:20,10,account-addresses-')->name('account.addresses');
            Route::put('/account/addresses/{address}/default', [AccountController::class, 'defaultAddress'])->middleware('throttle:30,10,account-addresses-default-')->whereNumber('address')->name('account.addresses.default');
            Route::get('/account/referrals', ReferralController::class)->name('account.referrals');
            Route::get('/orders/{order}/refunds', [RefundController::class, 'index'])->whereNumber('order')->name('refunds');
            Route::post('/orders/{order}/refunds', [RefundController::class, 'store'])->middleware('throttle:10,10,refunds-store-')->whereNumber('order')->name('refunds.store');
            Route::delete('/orders/{order}/refunds/{refund}', [RefundController::class, 'destroy'])->middleware('throttle:10,10,refunds-destroy-')->whereNumber(['order', 'refund'])->name('refunds.destroy');
            Route::get('/favorites', [AccountController::class, 'favorites'])->name('favorites');
            Route::post('/favorites', [AccountController::class, 'toggleFavorite'])->middleware('throttle:120,1,favorites-toggle-')->name('favorites.toggle');
            Route::get('/orders', [AccountController::class, 'orders'])->name('orders');
            Route::get('/invoices/{invoice}/pdf', [AccountController::class, 'invoicePdf'])->name('invoices.pdf');
            Route::post('/quote', [CartController::class, 'quote'])->middleware('throttle:180,1,quote-')->name('quote');
            Route::post('/checkout', [CartController::class, 'checkout'])->middleware('throttle:20,1,checkout-')->name('checkout');
        });

        Route::prefix('staff')->name('staff.')->group(function () {
            Route::get('/partners', [StaffController::class, 'partners'])->name('partners');
            Route::post('/partners', [StaffController::class, 'storePartner'])->middleware('throttle:30,10,staff-partners-store-')->name('partners.store');
            Route::post('/quote', [StaffController::class, 'quote'])->middleware('throttle:240,1,staff-quote-')->name('quote');
            Route::post('/sell', [StaffController::class, 'sell'])->middleware('throttle:60,1,staff-sell-')->name('sell');
            Route::get('/orders', [StaffController::class, 'orders'])->name('orders');
            Route::post('/card', [CounterPaymentController::class, 'store'])->middleware('throttle:60,1,staff-card-store-')->name('card.store');
            Route::get('/card/{token}', [CounterPaymentController::class, 'show'])->middleware('throttle:240,1,staff-card-show-')->name('card.show');
            Route::delete('/card/{token}', [CounterPaymentController::class, 'destroy'])->middleware('throttle:60,1,staff-card-destroy-')->name('card.destroy');
        });
    });
});

// The shop used to live at /store: keep old links and bookmarks working.
if ($path !== 'store') {
    Route::get('/store/{rest?}', fn (?string $rest = null) => redirect('/'.$path.($rest ? '/'.$rest : ''), 301))
        ->where('rest', '.*')->middleware('public')->name('store.legacy');
}
