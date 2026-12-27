<?php

namespace App\Modules\Store\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Sales\Models\PromoCode;
use App\Modules\Sales\Models\Promotion;
use App\Modules\Sales\Support\CheckoutPricer;
use App\Modules\Sales\Support\DeliveryRules;
use App\Modules\Sales\Support\Points;
use App\Modules\Sales\Support\Referrals;
use App\Modules\Sales\Support\Refunds;
use App\Modules\Sales\Support\SalesOrderService;
use App\Modules\Store\Support\PageHeaders;
use App\Modules\Store\Support\Shop;
use App\Modules\Store\Support\StaffGate;
use App\Modules\Store\Support\StorefrontPresenter;
use App\Support\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Who is signed in, the shop's settings and the catalogue at the prices of whoever is looking.
 */
class SessionController extends Controller
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly StorefrontPresenter $presenter,
        private readonly SalesOrderService $orders,
        private readonly StaffGate $staff,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $company = $this->context->current();
        $account = $request->user('customer');
        $customer = null;
        if ($account?->isActive() && $account->company_id === $company->id) {
            $profile = CustomerProfile::query()->where('company_id', $company->id)->where('customer_id', $account->customer_id)->with('customer')->first();
            $customer = $profile ? $this->presenter->account($account, $profile, $company, $this->orders) : null;
        }
        // Retail shops have no cashier screen: staff browse it like a shopper.
        $staff = Shop::isRetail() ? null : $this->staff->user($request);
        $retail = Shop::isRetail();
        // The home page advertises the promo code that ends soonest; without an end date there's nothing to count down to.
        $promo = PromoCode::query()->where('company_id', $company->id)->where('active', true)
            ->whereNotNull('valid_until')->where('valid_until', '>=', today())
            ->where(fn ($q) => $q->whereNull('valid_from')->orWhere('valid_from', '<=', today()))
            ->where(fn ($q) => $q->whereNull('max_uses')->orWhereColumn('used_count', '<', 'max_uses'))
            ->orderBy('valid_until')->first();

        return response()->json([
            'customer' => $customer,
            'staff' => $staff ? StorefrontPresenter::staff($staff, $company) : null,
            'csrfToken' => csrf_token(),
            'shop' => [
                'name' => $company->name,
                'legalName' => $company->legal_name,
                'abn' => $company->formattedAbn(),
                // A retail shop falls back to the group's contact details until the company has its own.
                'phone' => $company->phone ?: ($retail ? config('group.contact.phone') : null),
                'email' => $company->email ?: ($retail ? config('group.contact.email') : null),
                'address' => collect($company->addressLines())->implode(', ') ?: ($retail ? (string) config('group.contact.address') : ''),
                'gstRegistered' => (bool) $company->gst_registered,
                'pricesIncludeGst' => (bool) $company->prices_include_gst,
                'gstRate' => CheckoutPricer::gstRate($company),
                'deliveryFee' => (float) ($company->delivery_fee ?? 0),
                'freeDeliveryOver' => DeliveryRules::freeOver($company),
                // Everything that makes a delivery free, in one sentence.
                'freeDelivery' => DeliveryRules::summary($company),
                'feeDependsOnAddress' => DeliveryRules::dependsOnAddress($company),
                'points' => Points::enabled($company) ? [
                    'earn' => (float) $company->points_earn,
                    'signup' => $company->points_signup, 'perDollar' => $company->points_per_dollar, 'minRedeem' => $company->points_min_redeem, 'maxPercent' => $company->points_max_percent,
                    'signupWorth' => Points::worth($company, $company->points_signup),
                ] : null,
                // Points per $1 for each level of people a customer brings in. Null: no referrals here.
                'referrals' => Referrals::enabled($company) ? Referrals::rates($company) : null,
                // Null: refunds aren't asked for online.
                'refunds' => Refunds::policy($company),
                'deliveryMethods' => collect(CheckoutPricer::DELIVERY_METHODS)->map(fn ($label, $id) => ['id' => $id, 'label' => $retail && $id === 'pickup' ? 'Pick up from our store' : $label])->values(),
                'retail' => $retail,
                // Ways to pay without an account. None: people have to sign in to order.
                'guestPaymentMethods' => collect(StorefrontPresenter::guestPaymentMethods($company))->map(fn ($label, $id) => ['id' => $id, 'label' => $label])->values(),
                // Pictures behind the title of each page.
                'pageImages' => PageHeaders::for($company->id, Shop::key()),
                // Promotions that apply without a code; the products name theirs by id.
                'deals' => Promotion::current($company->id)->map(fn (Promotion $p) => [
                    'id' => $p->id, 'name' => $p->name, 'label' => $p->label($retail), 'endsOn' => $p->ends_on?->toDateString(),
                ])->values(),
                'promo' => $promo ? [
                    'code' => $promo->code,
                    'label' => $promo->label(),
                    'percent' => (float) $promo->percent,
                    'minSubtotal' => $promo->min_subtotal !== null ? (float) $promo->min_subtotal : null,
                    'validUntil' => $promo->valid_until->toDateString(),
                    'limited' => $promo->max_uses !== null,
                    // Valid through the whole last day, Sydney time.
                    'endsAt' => $promo->valid_until->copy()->endOfDay()->toIso8601String(),
                ] : null,
            ],
            'content' => ContentController::homeContent($company->id),
        ]);
    }

    public function catalog(Request $request): JsonResponse
    {
        $company = $this->context->current();
        $account = $request->user('customer');
        $profile = null;
        $withPrices = false;

        if ($partnerId = $request->integer('partner')) {
            // The cashier sees a partner's prices.
            $this->staff->authorize($request, 'pos.create');
            $profile = CustomerProfile::query()->where('company_id', $company->id)->where('customer_id', $partnerId)->firstOrFail();
            $withPrices = true;
        } elseif ($account?->isActive() && $account->company_id === $company->id) {
            $profile = CustomerProfile::query()->where('company_id', $company->id)->where('customer_id', $account->customer_id)->first();
            $withPrices = $profile !== null;
        } elseif (Shop::isRetail()) {
            // Retail prices are public.
            $withPrices = true;
        } elseif ($this->staff->user($request)?->can('pos.view')) {
            $withPrices = true;
        }

        $products = $this->presenter->products($company, $profile, $withPrices);

        return response()->json([
            'products' => $products,
            'categories' => collect($products)->pluck('category')->unique()->values(),
            'pricesShown' => $withPrices,
        ]);
    }
}
