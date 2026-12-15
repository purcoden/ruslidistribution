<?php

use App\Modules\Store\Http\Controllers\StoreAuthController;
use App\Modules\Store\Http\Controllers\StoreController;
use Illuminate\Support\Facades\Route;

// Web store for trade customers. Own guard and session; every page is scoped to the signed-in customer.
Route::prefix('store')->name('store.')->middleware(['web', 'store.company'])->group(function () {
    Route::middleware('guest:customer')->group(function () {
        Route::get('/login', [StoreAuthController::class, 'login'])->name('login');
        Route::post('/login', [StoreAuthController::class, 'authenticate'])->middleware('throttle:login')->name('login.store');
        Route::get('/register', [StoreAuthController::class, 'register'])->name('register');
        Route::post('/register', [StoreAuthController::class, 'store'])->middleware('throttle:5,10')->name('register.store');
    });

    Route::middleware('store.company:auth')->group(function () {
        Route::post('/logout', [StoreAuthController::class, 'logout'])->name('logout');
        Route::get('/', [StoreController::class, 'home'])->name('home');
        Route::get('/items', [StoreController::class, 'items'])->middleware('throttle:120,1')->name('items');
        Route::post('/preview', [StoreController::class, 'preview'])->middleware('throttle:120,1')->name('preview');
        Route::post('/checkout', [StoreController::class, 'checkout'])->middleware('throttle:20,1')->name('checkout');
        Route::get('/orders', [StoreController::class, 'orders'])->name('orders');
        Route::get('/orders/{order}', [StoreController::class, 'order'])->name('orders.show');
        Route::get('/invoices', [StoreController::class, 'invoices'])->name('invoices');
        Route::get('/invoices/{invoice}/pdf', [StoreController::class, 'invoicePdf'])->name('invoices.pdf');
    });
});
