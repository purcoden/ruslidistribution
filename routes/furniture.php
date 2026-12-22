<?php

use App\Modules\Store\Http\Controllers\Api\AccountController;
use App\Modules\Store\Http\Controllers\Api\AuthController;
use App\Modules\Store\Http\Controllers\Api\CartController;
use App\Modules\Store\Http\Controllers\Api\ContentController;
use App\Modules\Store\Http\Controllers\Api\EnquiryController;
use App\Modules\Store\Http\Controllers\Api\SessionController;
use App\Modules\Store\Http\Controllers\FurnitureStoreController;
use Illuminate\Support\Facades\Route;

// ANA Furniture's online shop: a React app at /ana-furniture (config store.furniture.path) on the same store API as ANA Food,
// run for the furniture company. Shoppers see prices without signing in and their accounts work straight away.
Route::prefix(trim(config('store.furniture.path'), '/'))->name('furniture.')->middleware(['web', 'store.company:any,furniture'])->group(function () {
    Route::get('/', FurnitureStoreController::class)->name('app');

    Route::prefix('api')->name('api.')->group(function () {
        Route::get('/session', [SessionController::class, 'show'])->name('session');
        Route::get('/catalog', [SessionController::class, 'catalog'])->middleware('throttle:120,1')->name('catalog');

        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('login');
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
        Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,10')->name('register');
        Route::post('/password/forgot', [AuthController::class, 'forgot'])->middleware('throttle:5,10')->name('password.forgot');
        Route::post('/password/reset', [AuthController::class, 'reset'])->middleware('throttle:10,10')->name('password.reset');
        Route::get('/articles', [ContentController::class, 'articles'])->middleware('throttle:120,1')->name('articles');
        Route::get('/articles/{slug}', [ContentController::class, 'article'])->middleware('throttle:120,1')->where('slug', '[a-z0-9-]+')->name('articles.show');
        Route::post('/enquiry', EnquiryController::class)->middleware('throttle:5,10')->name('enquiry');

        Route::middleware('store.company:auth,furniture')->group(function () {
            Route::patch('/account', [AccountController::class, 'update'])->name('account.update');
            Route::put('/account/password', [AccountController::class, 'password'])->middleware('throttle:10,10')->name('account.password');
            Route::post('/account/addresses', [AccountController::class, 'addAddress'])->middleware('throttle:20,10')->name('account.addresses');
            Route::get('/favorites', [AccountController::class, 'favorites'])->name('favorites');
            Route::post('/testimonials', [ContentController::class, 'submitTestimonial'])->middleware('throttle:5,60')->name('testimonials.store');
            Route::post('/favorites', [AccountController::class, 'toggleFavorite'])->middleware('throttle:120,1')->name('favorites.toggle');
            Route::get('/orders', [AccountController::class, 'orders'])->name('orders');
            Route::get('/invoices/{invoice}/pdf', [AccountController::class, 'invoicePdf'])->name('invoices.pdf');
            Route::post('/quote', [CartController::class, 'quote'])->middleware('throttle:180,1')->name('quote');
            Route::post('/checkout', [CartController::class, 'checkout'])->middleware('throttle:20,1')->name('checkout');
        });
    });
});
