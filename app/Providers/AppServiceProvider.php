<?php

namespace App\Providers;

use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\WaMessage;
use App\Modules\Campaigns\Models\WaNumber;
use App\Modules\Campaigns\Support\CloudApiGateway;
use App\Modules\Campaigns\Support\LogGateway;
use App\Modules\Campaigns\Support\WhatsAppGateway;
use App\Modules\Customers\Models\Customer;
use App\Modules\Documents\Models\Document;
use App\Modules\Messenger\Models\MessengerTask;
use App\Modules\Organization\Support\Access;
use App\Modules\Pipeline\Models\Opportunity;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Models\RateInquiry;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tickets\Models\Ticket;
use App\Modules\Tickets\Support\TicketScope;
use App\Modules\Visits\Models\LocationCorrection;
use App\Modules\Visits\Models\Visit;
use App\Policies\CampaignPolicy;
use App\Policies\CustomerPolicy;
use App\Policies\DocumentPolicy;
use App\Policies\LocationCorrectionPolicy;
use App\Policies\MessengerTaskPolicy;
use App\Policies\OpportunityPolicy;
use App\Policies\QuotationPolicy;
use App\Policies\RateInquiryPolicy;
use App\Policies\TaskPolicy;
use App\Policies\TicketPolicy;
use App\Policies\VisitPolicy;
use App\Policies\WaMessagePolicy;
use App\Policies\WaNumberPolicy;
use App\Support\CompanyContext;
use App\Support\CurrencyRegistry;
use App\Support\ShellData;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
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
        $this->app->scoped(CurrencyRegistry::class);
        $this->app->scoped(Access::class);
        $this->app->scoped(ShellData::class);
        $this->app->bind(WhatsAppGateway::class, fn () => config('services.whatsapp.driver') === 'cloud' ? new CloudApiGateway : new LogGateway);
    }

    public function boot(): void
    {
        Gate::policy(Customer::class, CustomerPolicy::class);
        Gate::policy(Opportunity::class, OpportunityPolicy::class);
        Gate::policy(Task::class, TaskPolicy::class);
        Gate::policy(Document::class, DocumentPolicy::class);
        Gate::policy(Campaign::class, CampaignPolicy::class);
        Gate::policy(MessengerTask::class, MessengerTaskPolicy::class);
        Gate::policy(Ticket::class, TicketPolicy::class);

        // Tiket bisa dibuka dari perusahaan mana pun milik pengguna tanpa ganti perusahaan: konteks dipasang per request.
        Route::bind('ticket', function (string $id) {
            $user = request()->user();
            abort_if($user === null, 404);

            return app(TicketScope::class)->enter($user, (int) $id);
        });
        Gate::policy(WaNumber::class, WaNumberPolicy::class);
        Gate::policy(WaMessage::class, WaMessagePolicy::class);
        Gate::policy(Quotation::class, QuotationPolicy::class);
        Gate::policy(RateInquiry::class, RateInquiryPolicy::class);
        Gate::policy(Visit::class, VisitPolicy::class);
        Gate::policy(LocationCorrection::class, LocationCorrectionPolicy::class);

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
