<?php

use App\Modules\Store\Http\Controllers\Api\AccountController;
use App\Modules\Store\Http\Controllers\Api\AuthController;
use App\Modules\Store\Http\Controllers\Api\CartController;
use App\Modules\Store\Http\Controllers\Api\ContentController;
use App\Modules\Store\Http\Controllers\Api\EnquiryController;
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
            Route::get('/catalog', [SessionController::class, 'catalog'])->middleware('throttle:120,1')->name('catalog');

            Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('login');
            Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
            Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,10')->name('register');
            Route::post('/password/forgot', [AuthController::class, 'forgot'])->middleware('throttle:5,10')->name('password.forgot');
            Route::post('/password/reset', [AuthController::class, 'reset'])->middleware('throttle:10,10')->name('password.reset');
            Route::get('/articles', [ContentController::class, 'articles'])->middleware('throttle:120,1')->name('articles');
            Route::get('/articles/{slug}', [ContentController::class, 'article'])->middleware('throttle:120,1')->where('slug', '[a-z0-9-]+')->name('articles.show');
            Route::get('/products/{product}/reviews', [ContentController::class, 'productReviews'])->middleware('throttle:120,1')->whereNumber('product')->name('products.reviews');
            Route::post('/enquiry', EnquiryController::class)->middleware('throttle:5,10')->name('enquiry');

            Route::middleware("store.company:auth,{$shop}")->group(function () {
                Route::patch('/account', [AccountController::class, 'update'])->name('account.update');
                Route::put('/account/password', [AccountController::class, 'password'])->middleware('throttle:10,10')->name('account.password');
                Route::post('/account/addresses', [AccountController::class, 'addAddress'])->middleware('throttle:20,10')->name('account.addresses');
                Route::get('/favorites', [AccountController::class, 'favorites'])->name('favorites');
                Route::post('/testimonials', [ContentController::class, 'submitTestimonial'])->middleware('throttle:20,60')->name('testimonials.store');
                Route::post('/favorites', [AccountController::class, 'toggleFavorite'])->middleware('throttle:120,1')->name('favorites.toggle');
                Route::get('/orders', [AccountController::class, 'orders'])->name('orders');
                Route::get('/invoices/{invoice}/pdf', [AccountController::class, 'invoicePdf'])->name('invoices.pdf');
                Route::post('/quote', [CartController::class, 'quote'])->middleware('throttle:180,1')->name('quote');
                Route::post('/checkout', [CartController::class, 'checkout'])->middleware('throttle:20,1')->name('checkout');
            });
        });
    });
}
