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
use App\Modules\Catalog\Http\Controllers\BrandController;
use App\Modules\Catalog\Http\Controllers\CategoryController;
use App\Modules\Catalog\Http\Controllers\ProductController;
use App\Modules\Customers\Http\Controllers\CustomerAccountController;
use App\Modules\Customers\Http\Controllers\CustomerAddressController;
use App\Modules\Customers\Http\Controllers\CustomerController;
use App\Modules\Customers\Http\Controllers\CustomerReferralController;
use App\Modules\Imports\Http\Controllers\ImportController;
use App\Modules\Inventory\Http\Controllers\AdjustmentController;
use App\Modules\Inventory\Http\Controllers\CountController;
use App\Modules\Inventory\Http\Controllers\LocationController;
use App\Modules\Inventory\Http\Controllers\StockController;
use App\Modules\Inventory\Http\Controllers\StockLimitController;
use App\Modules\Inventory\Http\Controllers\TransferController;
use App\Modules\Labels\Http\Controllers\LabelController;
use App\Modules\Labels\Http\Controllers\LabelReprintController;
use App\Modules\Labels\Http\Controllers\LabelTemplateController;
use App\Modules\Organization\Http\Controllers\CompanyController;
use App\Modules\Organization\Http\Controllers\RoleController;
use App\Modules\Organization\Http\Controllers\UserController;
use App\Modules\Purchasing\Http\Controllers\LandedCostController;
use App\Modules\Purchasing\Http\Controllers\PurchaseOrderController;
use App\Modules\Purchasing\Http\Controllers\ReceiptController;
use App\Modules\Purchasing\Http\Controllers\SuggestionController;
use App\Modules\Purchasing\Http\Controllers\SupplierController;
use App\Modules\Purchasing\Http\Controllers\SupplierReturnController;
use App\Modules\Sales\Http\Controllers\CounterPaymentController;
use App\Modules\Sales\Http\Controllers\CustomerPricingController;
use App\Modules\Sales\Http\Controllers\DeliveryController;
use App\Modules\Sales\Http\Controllers\InvoiceController;
use App\Modules\Sales\Http\Controllers\PaymentController;
use App\Modules\Sales\Http\Controllers\PaymentGatewayController;
use App\Modules\Sales\Http\Controllers\PaymentTermController;
use App\Modules\Sales\Http\Controllers\PosController;
use App\Modules\Sales\Http\Controllers\PriceBreakController;
use App\Modules\Sales\Http\Controllers\PriceLevelController;
use App\Modules\Sales\Http\Controllers\PricingItemController;
use App\Modules\Sales\Http\Controllers\ReceivablesController;
use App\Modules\Sales\Http\Controllers\RefundController;
use App\Modules\Sales\Http\Controllers\SalesOrderController;
use App\Modules\Sales\Models\PaymentGateway;
use App\Modules\Settings\Http\Controllers\CompanySettingsController;
use App\Modules\Settings\Http\Controllers\TaxCodeController;
use App\Modules\Store\Http\Controllers\Admin\EmailSettingsController;
use App\Modules\Store\Http\Controllers\Admin\PageHeaderController;
use App\Modules\Store\Http\Controllers\Admin\PromotionController;
use App\Modules\Store\Http\Controllers\Admin\StoreContentController;
use App\Modules\Store\Http\Controllers\Admin\StoreSettingsController;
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

        Route::get('/products', [ProductController::class, 'index'])->name('products.index');
        Route::get('/products/create', [ProductController::class, 'create'])->name('products.create');
        Route::post('/products', [ProductController::class, 'store'])->name('products.store');
        Route::get('/products/{product}', [ProductController::class, 'show'])->whereNumber('product')->name('products.show');
        Route::get('/products/{product}/edit', [ProductController::class, 'edit'])->whereNumber('product')->name('products.edit');
        Route::put('/products/{product}', [ProductController::class, 'update'])->whereNumber('product')->name('products.update');
        Route::put('/products/{product}/price-breaks', [PriceBreakController::class, 'update'])->whereNumber('product')->name('products.price-breaks');
        Route::post('/products/{product}/archive', [ProductController::class, 'archive'])->whereNumber('product')->name('products.archive');
        Route::post('/products/{product}/restore', [ProductController::class, 'restore'])->whereNumber('product')->name('products.restore');

        Route::get('/products/categories', [CategoryController::class, 'index'])->name('categories.index');
        Route::post('/products/categories', [CategoryController::class, 'store'])->name('categories.store');
        Route::put('/products/categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
        Route::delete('/products/categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');

        Route::get('/products/brands', [BrandController::class, 'index'])->name('brands.index');
        Route::post('/products/brands', [BrandController::class, 'store'])->name('brands.store');
        Route::put('/products/brands/{brand}', [BrandController::class, 'update'])->name('brands.update');
        Route::delete('/products/brands/{brand}', [BrandController::class, 'destroy'])->name('brands.destroy');

        Route::prefix('stock')->name('stock.')->group(function () {
            Route::get('/', [StockController::class, 'index'])->name('index');
            Route::get('/lookup', [StockController::class, 'lookup'])->middleware('throttle:120,1')->name('lookup');
            Route::get('/expiry', [StockController::class, 'expiry'])->name('expiry');
            Route::get('/limits', [StockLimitController::class, 'index'])->name('limits');
            Route::put('/limits/{location}', [StockLimitController::class, 'update'])->name('limits.update');
            Route::post('/limits/{location}/fill', [StockLimitController::class, 'fill'])->name('limits.fill');
            Route::get('/items/{variant}', [StockController::class, 'card'])->name('card');
            Route::put('/items/{variant}/locations/{location}', [StockController::class, 'updateSettings'])->name('settings');

            Route::get('/transfers', [TransferController::class, 'index'])->name('transfers.index');
            Route::get('/transfers/create', [TransferController::class, 'create'])->name('transfers.create');
            Route::post('/transfers', [TransferController::class, 'store'])->name('transfers.store');
            Route::get('/transfers/{transfer}', [TransferController::class, 'show'])->name('transfers.show');
            Route::get('/transfers/{transfer}/edit', [TransferController::class, 'edit'])->name('transfers.edit');
            Route::put('/transfers/{transfer}', [TransferController::class, 'update'])->name('transfers.update');
            Route::post('/transfers/{transfer}/send', [TransferController::class, 'send'])->name('transfers.send');
            Route::post('/transfers/{transfer}/receive', [TransferController::class, 'receive'])->name('transfers.receive');
            Route::post('/transfers/{transfer}/cancel', [TransferController::class, 'cancel'])->name('transfers.cancel');

            Route::get('/adjustments', [AdjustmentController::class, 'index'])->name('adjustments.index');
            Route::get('/adjustments/create', [AdjustmentController::class, 'create'])->name('adjustments.create');
            Route::post('/adjustments', [AdjustmentController::class, 'store'])->name('adjustments.store');
            Route::get('/adjustments/{adjustment}', [AdjustmentController::class, 'show'])->name('adjustments.show');
            Route::post('/adjustments/{adjustment}/approve', [AdjustmentController::class, 'approve'])->name('adjustments.approve');
            Route::post('/adjustments/{adjustment}/reject', [AdjustmentController::class, 'reject'])->name('adjustments.reject');

            Route::get('/counts', [CountController::class, 'index'])->name('counts.index');
            Route::post('/counts', [CountController::class, 'store'])->name('counts.store');
            Route::get('/counts/{count}', [CountController::class, 'show'])->name('counts.show');
            Route::post('/counts/{count}/lines', [CountController::class, 'record'])->middleware('throttle:240,1')->name('counts.lines.store');
            Route::delete('/counts/{count}/lines/{line}', [CountController::class, 'removeLine'])->name('counts.lines.destroy');
            Route::post('/counts/{count}/submit', [CountController::class, 'submit'])->name('counts.submit');
            Route::post('/counts/{count}/reopen', [CountController::class, 'reopen'])->name('counts.reopen');
            Route::post('/counts/{count}/approve', [CountController::class, 'approve'])->name('counts.approve');
            Route::post('/counts/{count}/cancel', [CountController::class, 'cancel'])->name('counts.cancel');
        });

        Route::prefix('import/{type}')->name('imports.')->whereIn('type', ['products', 'suppliers', 'customers'])->group(function () {
            Route::get('/', [ImportController::class, 'show'])->name('show');
            Route::get('/template.{format}', [ImportController::class, 'template'])->whereIn('format', ['xlsx', 'csv'])->name('template');
            Route::post('/', [ImportController::class, 'upload'])->middleware('throttle:20,1')->name('upload');
            Route::get('/{token}', [ImportController::class, 'preview'])->whereUuid('token')->name('preview');
            Route::post('/{token}', [ImportController::class, 'run'])->whereUuid('token')->name('run');
        });

        Route::prefix('labels')->name('labels.')->group(function () {
            Route::get('/', [LabelController::class, 'create'])->name('print');
            Route::post('/', [LabelController::class, 'print'])->middleware('throttle:30,1')->name('pdf');
            Route::get('/items', [LabelController::class, 'items'])->middleware('throttle:120,1')->name('items');
            Route::get('/reprint', [LabelReprintController::class, 'index'])->name('reprints');
            Route::delete('/reprint', [LabelReprintController::class, 'clear'])->name('reprints.clear');
            Route::delete('/reprint/{reprint}', [LabelReprintController::class, 'destroy'])->name('reprints.destroy');
            Route::get('/templates', [LabelTemplateController::class, 'index'])->name('templates.index');
            Route::get('/templates/create', [LabelTemplateController::class, 'create'])->name('templates.create');
            Route::post('/templates', [LabelTemplateController::class, 'store'])->name('templates.store');
            Route::get('/templates/{template}', [LabelTemplateController::class, 'edit'])->name('templates.edit');
            Route::put('/templates/{template}', [LabelTemplateController::class, 'update'])->name('templates.update');
            Route::delete('/templates/{template}', [LabelTemplateController::class, 'destroy'])->name('templates.destroy');
        });

        Route::prefix('purchasing')->name('purchasing.')->group(function () {
            Route::get('/orders', [PurchaseOrderController::class, 'index'])->name('orders.index');
            Route::get('/orders/create', [PurchaseOrderController::class, 'create'])->name('orders.create');
            Route::get('/orders/items', [PurchaseOrderController::class, 'items'])->middleware('throttle:120,1')->name('orders.items');
            Route::post('/orders', [PurchaseOrderController::class, 'store'])->name('orders.store');
            Route::get('/orders/{order}', [PurchaseOrderController::class, 'show'])->name('orders.show');
            Route::get('/orders/{order}/edit', [PurchaseOrderController::class, 'edit'])->name('orders.edit');
            Route::put('/orders/{order}', [PurchaseOrderController::class, 'update'])->name('orders.update');
            Route::get('/orders/{order}/pdf', [PurchaseOrderController::class, 'pdf'])->name('orders.pdf');
            Route::post('/orders/{order}/submit', [PurchaseOrderController::class, 'submit'])->name('orders.submit');
            Route::post('/orders/{order}/approve', [PurchaseOrderController::class, 'approve'])->name('orders.approve');
            Route::post('/orders/{order}/reject', [PurchaseOrderController::class, 'reject'])->name('orders.reject');
            Route::post('/orders/{order}/send', [PurchaseOrderController::class, 'send'])->middleware('throttle:20,1')->name('orders.send');
            Route::post('/orders/{order}/cancel', [PurchaseOrderController::class, 'cancel'])->name('orders.cancel');
            Route::post('/orders/{order}/close', [PurchaseOrderController::class, 'close'])->name('orders.close');

            Route::get('/receipts', [ReceiptController::class, 'index'])->name('receipts.index');
            Route::get('/orders/{order}/receive', [ReceiptController::class, 'create'])->name('receipts.create');
            Route::post('/orders/{order}/receive', [ReceiptController::class, 'store'])->name('receipts.store');
            Route::get('/receipts/{receipt}', [ReceiptController::class, 'show'])->name('receipts.show');
            Route::get('/receipts/{receipt}/photo', [ReceiptController::class, 'photo'])->name('receipts.photo');

            Route::get('/orders/{order}/costs/create', [LandedCostController::class, 'create'])->name('costs.create');
            Route::post('/orders/{order}/costs', [LandedCostController::class, 'store'])->name('costs.store');
            Route::get('/costs/{cost}', [LandedCostController::class, 'show'])->name('costs.show');

            Route::get('/returns', [SupplierReturnController::class, 'index'])->name('returns.index');
            Route::get('/returns/create', [SupplierReturnController::class, 'create'])->name('returns.create');
            Route::post('/returns', [SupplierReturnController::class, 'store'])->name('returns.store');
            Route::get('/returns/{return}', [SupplierReturnController::class, 'show'])->name('returns.show');

            Route::get('/suggestions', [SuggestionController::class, 'index'])->name('suggestions.index');
            Route::post('/suggestions', [SuggestionController::class, 'store'])->name('suggestions.store');
        });

        Route::get('/suppliers', [SupplierController::class, 'index'])->name('suppliers.index');
        Route::get('/suppliers/create', [SupplierController::class, 'create'])->name('suppliers.create');
        Route::post('/suppliers', [SupplierController::class, 'store'])->name('suppliers.store');
        Route::get('/suppliers/{supplier}', [SupplierController::class, 'show'])->name('suppliers.show');
        Route::get('/suppliers/{supplier}/edit', [SupplierController::class, 'edit'])->name('suppliers.edit');
        Route::put('/suppliers/{supplier}', [SupplierController::class, 'update'])->name('suppliers.update');

        Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
        Route::get('/customers/accounts', [CustomerAccountController::class, 'index'])->name('customers.accounts.index');
        Route::post('/customers/accounts/{account}/approve', [CustomerAccountController::class, 'approve'])->name('customers.accounts.approve');
        Route::post('/customers/accounts/{account}/disable', [CustomerAccountController::class, 'disable'])->name('customers.accounts.disable');
        Route::get('/customers/referrals', [CustomerReferralController::class, 'index'])->name('customers.referrals.index');
        Route::put('/customers/{customer}/referrer', [CustomerReferralController::class, 'update'])->name('customers.referrer.update');
        Route::get('/customers/create', [CustomerController::class, 'create'])->name('customers.create');
        Route::get('/customers/lookup', [CustomerController::class, 'lookup'])->middleware('throttle:60,1')->name('customers.lookup');
        Route::post('/customers', [CustomerController::class, 'store'])->name('customers.store');
        Route::post('/customers/{customer}/attach', [CustomerController::class, 'attach'])->name('customers.attach');
        Route::get('/customers/{customer}', [CustomerController::class, 'show'])->whereNumber('customer')->name('customers.show');
        Route::get('/customers/{customer}/edit', [CustomerController::class, 'edit'])->name('customers.edit');
        Route::put('/customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
        Route::delete('/customers/{customer}', [CustomerController::class, 'destroy'])->name('customers.destroy');
        Route::get('/customers/{customer}/pricing', [CustomerPricingController::class, 'edit'])->name('customers.pricing.edit');
        Route::put('/customers/{customer}/pricing', [CustomerPricingController::class, 'update'])->name('customers.pricing.update');
        Route::post('/customers/{customer}/points', [CustomerPricingController::class, 'points'])->name('customers.points.store');
        Route::get('/pricing/items', PricingItemController::class)->middleware('throttle:120,1')->name('pricing.items');
        Route::prefix('/customers/{customer}/addresses')->name('customers.addresses.')->group(function () {
            Route::get('/create', [CustomerAddressController::class, 'create'])->name('create');
            Route::post('/', [CustomerAddressController::class, 'store'])->name('store');
            Route::get('/{address}/edit', [CustomerAddressController::class, 'edit'])->name('edit');
            Route::put('/{address}', [CustomerAddressController::class, 'update'])->name('update');
            Route::post('/{address}/default', [CustomerAddressController::class, 'makeDefault'])->name('default');
            Route::delete('/{address}', [CustomerAddressController::class, 'destroy'])->name('destroy');
        });

        Route::prefix('pos')->name('pos.')->group(function () {
            Route::get('/', [PosController::class, 'index'])->name('index');
            Route::get('/items', [PosController::class, 'items'])->middleware('throttle:240,1')->name('items');
            Route::post('/preview', [PosController::class, 'preview'])->middleware('throttle:240,1')->name('preview');
            Route::post('/sales', [PosController::class, 'store'])->middleware('throttle:60,1')->name('store');
            Route::get('/receipts/{order}', [PosController::class, 'receipt'])->name('receipt');
            // Card payments through Square: a QR code to scan, or the Square Terminal.
            Route::post('/card', [CounterPaymentController::class, 'store'])->middleware('throttle:60,1')->name('card.store');
            Route::get('/card/{token}', [CounterPaymentController::class, 'show'])->middleware('throttle:240,1')->name('card.show');
            Route::delete('/card/{token}', [CounterPaymentController::class, 'destroy'])->middleware('throttle:60,1')->name('card.destroy');
        });

        Route::prefix('sales')->name('sales.')->group(function () {
            Route::get('/orders', [SalesOrderController::class, 'index'])->name('orders.index');
            Route::get('/orders/create', [SalesOrderController::class, 'create'])->name('orders.create');
            Route::post('/orders', [SalesOrderController::class, 'store'])->middleware('throttle:60,1')->name('orders.store');
            Route::post('/orders/preview', [SalesOrderController::class, 'preview'])->middleware('throttle:120,1')->name('orders.preview');
            Route::get('/customers', [SalesOrderController::class, 'customers'])->middleware('throttle:120,1')->name('customers');
            Route::get('/items', [SalesOrderController::class, 'items'])->middleware('throttle:120,1')->name('items');
            Route::get('/orders/{order}', [SalesOrderController::class, 'show'])->name('orders.show');
            Route::get('/orders/{order}/edit', [SalesOrderController::class, 'edit'])->name('orders.edit');
            Route::put('/orders/{order}', [SalesOrderController::class, 'update'])->name('orders.update');
            Route::post('/orders/{order}/approve', [SalesOrderController::class, 'approve'])->name('orders.approve');
            Route::post('/orders/{order}/reject', [SalesOrderController::class, 'reject'])->name('orders.reject');
            Route::post('/orders/{order}/progress', [SalesOrderController::class, 'progress'])->name('orders.progress');
            Route::post('/orders/{order}/cancel', [SalesOrderController::class, 'cancel'])->name('orders.cancel');
            Route::get('/orders/{order}/pdf', [SalesOrderController::class, 'pdf'])->name('orders.pdf');
            Route::get('/orders/{order}/dispatch', [DeliveryController::class, 'create'])->name('orders.dispatch');
            Route::post('/orders/{order}/dispatch', [DeliveryController::class, 'store'])->middleware('throttle:30,1')->name('orders.dispatch.store');

            Route::get('/deliveries', [DeliveryController::class, 'index'])->name('deliveries.index');
            Route::get('/deliveries/{note}', [DeliveryController::class, 'show'])->name('deliveries.show');
            Route::get('/deliveries/{note}/pdf', [DeliveryController::class, 'pdf'])->name('deliveries.pdf');
            Route::post('/deliveries/{note}/delivered', [DeliveryController::class, 'delivered'])->name('deliveries.delivered');

            Route::get('/invoices', [InvoiceController::class, 'index'])->name('invoices.index');
            Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
            Route::get('/invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->name('invoices.pdf');
            Route::post('/invoices/{invoice}/email', [InvoiceController::class, 'email'])->middleware('throttle:20,1')->name('invoices.email');
            Route::get('/invoices/{invoice}/credit', [InvoiceController::class, 'credit'])->name('invoices.credit');
            Route::post('/invoices/{invoice}/credit', [InvoiceController::class, 'storeCredit'])->name('invoices.credit.store');

            Route::get('/refunds', [RefundController::class, 'index'])->name('refunds.index');
            Route::get('/orders/{order}/refund', [RefundController::class, 'create'])->name('refunds.create');
            Route::post('/orders/{order}/refund', [RefundController::class, 'store'])->name('refunds.store');
            Route::get('/refunds/{refund}', [RefundController::class, 'show'])->name('refunds.show');
            Route::get('/refunds/{refund}/photos/{photo}', [RefundController::class, 'photo'])->whereNumber('photo')->name('refunds.photo');
            Route::post('/refunds/{refund}/approve', [RefundController::class, 'approve'])->name('refunds.approve');
            Route::post('/refunds/{refund}/decline', [RefundController::class, 'decline'])->name('refunds.decline');
            Route::post('/refunds/{refund}/pay', [RefundController::class, 'pay'])->name('refunds.pay');

            Route::get('/payments', [PaymentController::class, 'index'])->name('payments.index');
            Route::get('/payments/create', [PaymentController::class, 'create'])->name('payments.create');
            Route::post('/payments', [PaymentController::class, 'store'])->middleware('throttle:60,1')->name('payments.store');
            Route::post('/online-payments/{onlinePayment}/refund', [PaymentController::class, 'sendBack'])->middleware('throttle:20,1')->name('payments.send-back');

            Route::get('/receivables', [ReceivablesController::class, 'index'])->name('receivables.index');
            Route::get('/receivables/{customer}/statement', [ReceivablesController::class, 'statement'])->name('receivables.statement');
        });

        Route::get('/companies', [CompanyController::class, 'index'])->name('companies.index');

        Route::redirect('/settings', '/admin-panel/settings/company')->name('settings');
        Route::prefix('settings')->name('settings.')->group(function () {
            Route::get('/company', [CompanySettingsController::class, 'edit'])->name('company');
            Route::put('/company/details', [CompanySettingsController::class, 'updateDetails'])->name('company.details');
            Route::put('/company/gst', [CompanySettingsController::class, 'updateGst'])->name('company.gst');
            Route::put('/company/products', [CompanySettingsController::class, 'updateProducts'])->name('company.products');
            Route::put('/company/stock', [CompanySettingsController::class, 'updateStock'])->name('company.stock');

            Route::get('/locations', [LocationController::class, 'index'])->name('locations.index');
            Route::get('/locations/create', [LocationController::class, 'create'])->name('locations.create');
            Route::post('/locations', [LocationController::class, 'store'])->name('locations.store');
            Route::get('/locations/{location}', [LocationController::class, 'edit'])->name('locations.edit');
            Route::put('/locations/{location}', [LocationController::class, 'update'])->name('locations.update');
            Route::post('/locations/{location}/bins', [LocationController::class, 'storeBins'])->name('locations.bins.store');
            Route::delete('/locations/{location}/bins/{bin}', [LocationController::class, 'destroyBin'])->name('locations.bins.destroy');

            Route::get('/tax-codes', [TaxCodeController::class, 'index'])->name('tax-codes.index');
            Route::get('/tax-codes/create', [TaxCodeController::class, 'create'])->name('tax-codes.create');
            Route::post('/tax-codes', [TaxCodeController::class, 'store'])->name('tax-codes.store');
            Route::get('/tax-codes/{taxCode}/edit', [TaxCodeController::class, 'edit'])->name('tax-codes.edit');
            Route::put('/tax-codes/{taxCode}', [TaxCodeController::class, 'update'])->name('tax-codes.update');

            Route::get('/price-levels', [PriceLevelController::class, 'index'])->name('price-levels.index');
            Route::post('/price-levels', [PriceLevelController::class, 'store'])->name('price-levels.store');
            Route::put('/price-levels/tiers', [PriceLevelController::class, 'updateTiers'])->name('price-levels.tiers');
            Route::post('/price-levels/tiers/move-up', [PriceLevelController::class, 'moveUp'])->name('price-levels.move-up');
            Route::get('/price-levels/{priceLevel}', [PriceLevelController::class, 'edit'])->name('price-levels.edit');
            Route::put('/price-levels/{priceLevel}', [PriceLevelController::class, 'update'])->name('price-levels.update');

            Route::get('/store', [StoreSettingsController::class, 'edit'])->name('store');
            Route::put('/store', [StoreSettingsController::class, 'update'])->name('store.update');
            Route::put('/store/points', [StoreSettingsController::class, 'updatePoints'])->name('store.points');
            Route::put('/store/refunds', [StoreSettingsController::class, 'updateRefunds'])->name('store.refunds');
            Route::put('/store/refundable', [StoreSettingsController::class, 'updateRefundable'])->name('store.refundable');
            Route::put('/store/referrals', [StoreSettingsController::class, 'updateReferrals'])->name('store.referrals');
            Route::prefix('emails')->controller(EmailSettingsController::class)->group(function () {
                Route::get('/', 'edit')->name('emails');
                Route::put('/', 'update')->name('emails.update');
                Route::get('/preview/{kind}', 'preview')->name('emails.preview');
                Route::post('/test', 'test')->middleware('throttle:10,10')->name('emails.test');
            });
            Route::prefix('promotions')->controller(PromotionController::class)->group(function () {
                Route::get('/', 'index')->name('promotions');
                Route::get('/create', 'create')->name('promotions.create');
                Route::post('/', 'store')->name('promotions.store');
                Route::get('/{promotion}/edit', 'edit')->whereNumber('promotion')->name('promotions.edit');
                Route::put('/{promotion}', 'update')->whereNumber('promotion')->name('promotions.update');
                Route::delete('/{promotion}', 'destroy')->whereNumber('promotion')->name('promotions.destroy');
            });
            Route::post('/store/promos', [StoreSettingsController::class, 'storePromo'])->name('store.promos.store');
            Route::get('/store/promos/{promo}/edit', [StoreSettingsController::class, 'editPromo'])->whereNumber('promo')->name('store.promos.edit');
            Route::put('/store/promos/{promo}', [StoreSettingsController::class, 'updatePromo'])->whereNumber('promo')->name('store.promos.update');
            Route::post('/store/sales', [StoreSettingsController::class, 'storeSale'])->name('store.sales.store');
            Route::delete('/store/sales/{product}', [StoreSettingsController::class, 'destroySale'])->whereNumber('product')->name('store.sales.destroy');

            Route::get('/content', [StoreContentController::class, 'index'])->name('content');
            Route::get('/content/articles/create', [StoreContentController::class, 'createArticle'])->name('content.articles.create');
            Route::post('/content/articles', [StoreContentController::class, 'storeArticle'])->name('content.articles.store');
            Route::get('/content/articles/{article}/edit', [StoreContentController::class, 'editArticle'])->whereNumber('article')->name('content.articles.edit');
            Route::put('/content/articles/{article}', [StoreContentController::class, 'updateArticle'])->whereNumber('article')->name('content.articles.update');
            Route::delete('/content/articles/{article}', [StoreContentController::class, 'destroyArticle'])->whereNumber('article')->name('content.articles.destroy');
            Route::get('/content/pages/{page}', [PageHeaderController::class, 'edit'])->name('content.pages.edit');
            Route::post('/content/pages/{page}', [PageHeaderController::class, 'store'])->name('content.pages.store');
            Route::patch('/content/page-images/{image}', [PageHeaderController::class, 'move'])->whereNumber('image')->name('content.page-images.move');
            Route::delete('/content/page-images/{image}', [PageHeaderController::class, 'destroy'])->whereNumber('image')->name('content.page-images.destroy');
            Route::post('/content/testimonials', [StoreContentController::class, 'storeTestimonial'])->name('content.testimonials.store');
            Route::get('/content/testimonials/{testimonial}/edit', [StoreContentController::class, 'editTestimonial'])->whereNumber('testimonial')->name('content.testimonials.edit');
            Route::put('/content/testimonials/{testimonial}', [StoreContentController::class, 'updateTestimonial'])->whereNumber('testimonial')->name('content.testimonials.update');
            Route::delete('/content/testimonials/{testimonial}', [StoreContentController::class, 'destroyTestimonial'])->whereNumber('testimonial')->name('content.testimonials.destroy');

            Route::get('/online-payments', [PaymentGatewayController::class, 'index'])->name('gateways.index');
            Route::put('/online-payments/square', [PaymentGatewayController::class, 'square'])->middleware('throttle:20,1')->name('gateways.square');
            Route::put('/online-payments/paypal', [PaymentGatewayController::class, 'paypal'])->middleware('throttle:20,1')->name('gateways.paypal');
            Route::put('/online-payments/wise', [PaymentGatewayController::class, 'wise'])->name('gateways.wise');
            Route::post('/online-payments/square/terminal', [PaymentGatewayController::class, 'pair'])->middleware('throttle:20,1')->name('gateways.pair');
            Route::delete('/online-payments/{provider}', [PaymentGatewayController::class, 'destroy'])->whereIn('provider', array_keys(PaymentGateway::PROVIDERS))->name('gateways.destroy');

            Route::get('/payment-terms', [PaymentTermController::class, 'index'])->name('payment-terms.index');
            Route::get('/payment-terms/create', [PaymentTermController::class, 'create'])->name('payment-terms.create');
            Route::post('/payment-terms', [PaymentTermController::class, 'store'])->name('payment-terms.store');
            Route::put('/payment-terms/policy', [PaymentTermController::class, 'updatePolicy'])->name('payment-terms.policy');
            Route::put('/payment-terms/web', [PaymentTermController::class, 'updateWebPayments'])->name('payment-terms.web');
            Route::get('/payment-terms/{paymentTerm}/edit', [PaymentTermController::class, 'edit'])->name('payment-terms.edit');
            Route::put('/payment-terms/{paymentTerm}', [PaymentTermController::class, 'update'])->name('payment-terms.update');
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
