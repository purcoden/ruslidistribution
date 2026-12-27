<?php

namespace App\Providers;

use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Purchasing\Models\GoodsReceipt;
use App\Modules\Purchasing\Models\LandedCost;
use App\Modules\Purchasing\Models\SupplierReturn;
use App\Support\CompanyAccess;
use App\Support\CompanyContext;
use App\Support\ShellData;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Scoped: one instance per request or job, so it's safe under Octane and queue workers.
        $this->app->scoped(CompanyContext::class);
        $this->app->scoped(ShellData::class);
        $this->app->scoped(CompanyAccess::class);
    }

    public function boot(): void
    {
        // Short, stable names for documents referenced by stock movements.
        Relation::morphMap([
            'transfer' => StockTransfer::class,
            'adjustment' => StockAdjustment::class,
            'count' => StockCount::class,
            'receipt' => GoodsReceipt::class,
            'landed_cost' => LandedCost::class,
            'supplier_return' => SupplierReturn::class,
        ]);

        // Behind https (production, or a tunnel such as Cloudflare in front of a local server),
        // links and asset URLs must be https too or the browser blocks the CSS and JS as mixed content.
        if ($this->app->isProduction() || str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        // Page shell data is computed once per request, only when the layout is actually rendered.
        View::composer(['layouts.app', 'dashboard'], function ($view): void {
            if (auth()->check() && app(CompanyContext::class)->id() !== null) {
                $view->with(app(ShellData::class)->for(auth()->user()));
            }
        });

        Date::use(CarbonImmutable::class);

        // Catch lazy loading, missing attributes and stray mass assignment during development.
        Model::shouldBeStrict(! $this->app->isProduction());

        Password::defaults(fn () => Password::min(12)->mixedCase()->numbers()->uncompromised());

        // Request floods per IP address, on top of the failed-attempt limits in LoginRequest.
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(20)->by('login|'.$request->ip()));
        // Guests can order without an account: also limited per email address, as every order sends an email.
        RateLimiter::for('retail-checkout', fn (Request $request) => $request->user('customer') ? Limit::perMinute(20)->by('checkout|'.$request->user('customer')->id) : [
            Limit::perMinutes(10, 30)->by('guest-checkout|'.$request->ip()),
            Limit::perMinutes(10, 8)->by('guest-checkout|'.mb_strtolower(is_string($email = $request->input('guest.email')) ? $email : '').'|'.$request->ip()),
        ]);
        RateLimiter::for('two-factor', fn (Request $request) => Limit::perMinute(10)->by('two-factor|'.$request->ip()));
    }
}
