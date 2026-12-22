<?php

namespace App\Modules\Store\Http\Middleware;

use App\Modules\Organization\Models\Company;
use App\Modules\Store\Support\Shop;
use App\Support\CompanyContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Each web store belongs to one company (store.company:{mode},{shop}). Sets it as the current company; with "auth" it answers 401 to anyone but an approved customer of it.
 */
class StoreContext
{
    public function __construct(private readonly CompanyContext $context) {}

    public function handle(Request $request, Closure $next, string $mode = 'any', string $shop = Shop::FOOD): Response
    {
        $request->attributes->set('shop', $shop === Shop::FURNITURE ? Shop::FURNITURE : Shop::FOOD);
        $company = Company::query()->where('code', Shop::companyCode($shop))->first();
        abort_if($company === null, 404);
        $this->context->set($company);

        if ($mode === 'auth') {
            $account = $request->user('customer');
            if (! $account) {
                return response()->json(['message' => Shop::isRetail() ? 'Please sign in to your account.' : 'Please sign in to your trade account.'], 401);
            }
            if (! $account->isActive() || $account->company_id !== $company->id) {
                auth('customer')->logout();
                $request->session()->regenerateToken();

                return response()->json(['message' => 'This account is not active. Please contact us.'], 401);
            }
        }

        return $next($request);
    }
}
