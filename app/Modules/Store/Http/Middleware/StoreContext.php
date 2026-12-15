<?php

namespace App\Modules\Store\Http\Middleware;

use App\Modules\Organization\Models\Company;
use App\Support\CompanyContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * The web store belongs to one company. Sets it as the current company and keeps unapproved or disabled accounts out.
 */
class StoreContext
{
    public function __construct(private readonly CompanyContext $context) {}

    public function handle(Request $request, Closure $next, string $mode = 'any'): Response
    {
        $company = Company::query()->where('code', config('store.company'))->first();
        abort_if($company === null, 404);
        $this->context->set($company);
        View::share('storeCompany', $company);

        if ($mode === 'auth') {
            $account = $request->user('customer');
            if (! $account) {
                return redirect()->guest(route('store.login'));
            }
            if (! $account->isActive() || $account->company_id !== $company->id) {
                auth('customer')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('store.login')->withErrors(['email' => 'This account is not active. Please contact us.']);
            }
            View::share('account', $account);
        }

        return $next($request);
    }
}
