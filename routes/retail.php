<?php

use App\Modules\Store\Http\Controllers\Api\AccountController;
use App\Modules\Store\Http\Controllers\Api\AuthController;
use App\Modules\Store\Http\Controllers\Api\CartController;
use App\Modules\Store\Http\Controllers\Api\ContentController;
use App\Modules\Store\Http\Controllers\Api\EnquiryController;
use App\Modules\Store\Http\Controllers\Api\ReferralController;
use App\Modules\Store\Http\Controllers\Api\RefundController;
use App\Modules\Store\Http\Controllers\Api\SessionController;
use App\Modules\Store\Http\Controllers\RetailStoreController;
use App\Modules\Store\Support\Shop;
use Illuminate\Support\Facades\Route;

// The retail online shops: ANA Furniture at /ana-furniture and ANA Shop at /ana-shop (config store.{shop}.path). One React app
// (resources/retail) on the same store API as ANA Food, run for each shop's company. Shoppers see prices without signing in
// and their accounts work straight away. Route names: furniture.* and grocery.*.
foreach (Shop::RETAIL as $shop => $name) {
    Route::prefix(trim(config("store.{$shop}.path"), '/'))->name("{$name}.")->middleware(['web', "store.company:any,{$shop}"])->group(function () use ($shop) {
        Route::get('/', RetailStoreController::class)->name('app');

        Route::prefix('api')->name('api.')->group(function () use ($shop) {
            Route::get('/session', [SessionController::class, 'show'])->name('session');
            Route::get('/catalog', [SessionController::class, 'catalog'])->middleware('throttle:120,1,catalog-')->name('catalog');

            Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('login');
            Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
            Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,10,register-')->name('register');
            Route::post('/password/forgot', [AuthController::class, 'forgot'])->middleware('throttle:5,10,password-forgot-')->name('password.forgot');
            Route::post('/password/reset', [AuthController::class, 'reset'])->middleware('throttle:10,10,password-reset-')->name('password.reset');
            Route::get('/articles', [ContentController::class, 'articles'])->middleware('throttle:120,1,articles-')->name('articles');
            Route::get('/articles/{slug}', [ContentController::class, 'article'])->middleware('throttle:120,1,articles-show-')->where('slug', '[a-z0-9-]+')->name('articles.show');
            Route::get('/products/{product}/reviews', [ContentController::class, 'productReviews'])->middleware('throttle:120,1,products-reviews-')->whereNumber('product')->name('products.reviews');
            Route::post('/basket', [CartController::class, 'basket'])->middleware('throttle:180,1,basket-')->name('basket');
            // Also for guests, who send their name, email and phone with the order.
            Route::post('/quote', [CartController::class, 'quote'])->middleware('throttle:180,1,quote-')->name('quote');
            Route::post('/checkout', [CartController::class, 'checkout'])->middleware('throttle:retail-checkout')->name('checkout');
            Route::post('/enquiry', EnquiryController::class)->middleware('throttle:5,10,enquiry-')->name('enquiry');

            Route::middleware("store.company:auth,{$shop}")->group(function () {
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
                Route::post('/testimonials', [ContentController::class, 'submitTestimonial'])->middleware('throttle:20,60,testimonials-store-')->name('testimonials.store');
                Route::post('/favorites', [AccountController::class, 'toggleFavorite'])->middleware('throttle:120,1,favorites-toggle-')->name('favorites.toggle');
                Route::get('/orders', [AccountController::class, 'orders'])->name('orders');
                Route::get('/invoices/{invoice}/pdf', [AccountController::class, 'invoicePdf'])->name('invoices.pdf');
            });
        });
    });
}
