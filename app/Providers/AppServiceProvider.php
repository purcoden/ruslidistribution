<?php

namespace App\Providers;

use App\Support\CompanyContext;
use App\Support\ShellData;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Scoped: satu instance per request atau job, sehingga aman untuk Octane dan queue worker.
        $this->app->scoped(CompanyContext::class);
        $this->app->scoped(ShellData::class);
    }

    public function boot(): void
    {
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        // Data kerangka halaman dihitung sekali per permintaan, hanya saat layout benar-benar dirender.
        View::composer(['layouts.app', 'dashboard'], function ($view): void {
            if (auth()->check() && app(CompanyContext::class)->id() !== null) {
                $view->with(app(ShellData::class)->for(auth()->user()));
            }
        });

        Date::use(CarbonImmutable::class);

        // Menangkap lazy loading, atribut yang hilang, dan mass assignment liar saat pengembangan.
        Model::shouldBeStrict(! $this->app->isProduction());

        Password::defaults(fn () => Password::min(12)->mixedCase()->numbers()->uncompromised());
    }
}
