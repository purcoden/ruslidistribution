<?php

namespace App\Modules\Store\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Organization\Models\Company;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Support\CheckoutPricer;
use App\Modules\Sales\Support\OrderPricer;
use App\Modules\Sales\Support\Points;
use App\Modules\Sales\Support\SalesOrderService;
use App\Modules\Store\Support\CartLines;
use App\Modules\Store\Support\GuestCustomer;
use App\Modules\Store\Support\ShipTo;
use App\Modules\Store\Support\Shop;
use App\Modules\Store\Support\StorefrontPresenter;
use App\Support\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Prices the basket and places the order. The browser sends only items, units and quantities.
 */
class CartController extends Controller
{
    public function __construct(private readonly CompanyContext $context, private readonly SalesOrderService $orders) {}

    public function quote(Request $request): JsonResponse
    {
        $customer = $this->buyer($request)?->customer;
        $data = $request->validate(CartLines::rules() + [
            'promoCode' => ['nullable', 'string', 'max:30'],
            'deliveryMethod' => ['nullable', Rule::in(array_keys(CheckoutPricer::DELIVERY_METHODS))],
            'paymentMethod' => ['nullable', Rule::in(array_keys(SalesOrderService::PAYMENT_METHODS))],
            'points' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            // Where the goods go decides the delivery fee; an address still being chosen is null.
            'places' => ['nullable', 'array', 'list', 'max:'.ShipTo::MAX],
            'places.*.addressId' => ['nullable', 'integer'],
            'places.*.suburb' => ['nullable', 'string', 'max:80'],
            'places.*.postcode' => ['nullable', 'digits:4'],
        ]);
        $lines = CartLines::toOrderLines($this->context->id(), $data['items']);
        $preview = $this->orders->preview($this->context->current(), $customer, $lines, null, [
            'promo_code' => $data['promoCode'] ?? null, 'delivery_method' => $data['deliveryMethod'] ?? 'delivery', 'payment_method' => $data['paymentMethod'] ?? null,
            'places' => ShipTo::places($customer, $data['places'] ?? []),
        ] + (isset($data['points']) ? ['points' => (int) $data['points']] : []));

        return response()->json(CartLines::totals($preview, $data['items']) + [
            'refuse' => $preview['refuse'],
            'needsApproval' => $preview['approval'] !== [],
            'warnings' => $preview['warnings'],
        ]);
    }

    /**
     * The basket at a retail shop's prices with its promotions, also before signing in. No delivery, codes or points yet.
     */
    public function basket(Request $request, OrderPricer $pricer): JsonResponse
    {
        $company = $this->context->current();
        $profile = $this->signedIn($request);
        $items = $request->validate(CartLines::rules())['items'];
        $priced = $pricer->price($company, $profile, CartLines::toOrderLines($company->id, $items));

        return response()->json(CartLines::totals($priced, $items) + ['earns' => Points::earned($company, array_sum(array_column($priced['lines'], $company->prices_include_gst ? 'total' : 'net')))]);
    }

    public function checkout(Request $request): JsonResponse
    {
        $profile = $this->buyer($request);
        $company = $this->context->current();
        $data = $request->validate(CartLines::rules() + [
            'promoCode' => ['nullable', 'string', 'max:30'],
            'deliveryMethod' => ['required', Rule::in(array_keys(CheckoutPricer::DELIVERY_METHODS))],
            'paymentMethod' => ['required', Rule::in(array_keys($profile ? StorefrontPresenter::paymentMethods($this->orders, $company, $profile) : StorefrontPresenter::guestPaymentMethods($company)))],
            'points' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'phone' => ['nullable', 'string', 'max:30'],
            'deliveryDate' => ['nullable', 'date', 'after_or_equal:tomorrow'],
            'reference' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:500'],
        ] + ShipTo::rules($company->id, $profile?->customer_id) + ($profile ? [] : GuestCustomer::rules()), ShipTo::messages() + GuestCustomer::messages());
        if ($profile) {
            $order = $this->place($company, $profile, $data);
        } else {
            // An order that can't be taken leaves no guest behind.
            [$order, $profile] = DB::transaction(function () use ($request, $company, $data) {
                $profile = GuestCustomer::profile($request, $company, $data['guest']);

                return [$this->place($company, $profile, ['phone' => $data['guest']['phone'], 'points' => 0] + $data), $profile];
            });
            GuestCustomer::remember($request, $company, $profile->customer);
        }

        return response()->json(['order' => StorefrontPresenter::order($order->fresh(), Invoice::query()->whereRaw('0 = 1')->get(), StorefrontPresenter::tier($profile))]);
    }

    /** @param  array<string, mixed>  $data */
    private function place(Company $company, CustomerProfile $profile, array $data): SalesOrder
    {
        $deliver = $data['deliveryMethod'] === 'delivery';
        $destinations = $deliver ? ShipTo::resolve($profile->customer, $data['destinations'], $data['items'], $data['phone'] ?? null) : [];

        $order = $this->orders->save($company, null, [
            'customer' => $profile->customer,
            'delivery_date' => $data['deliveryDate'] ?? null,
            'destinations' => $destinations,
            'delivery_instructions' => ($data['phone'] ?? null) ? 'Contact '.$data['phone'] : null,
            'customer_reference' => $data['reference'] ?? null,
            'notes' => $data['notes'] ?? null,
            'channel' => 'web',
            'delivery_method' => $data['deliveryMethod'],
            'payment_method' => $data['paymentMethod'],
            'promo_code' => $data['promoCode'] ?? null,
            'points' => (int) ($data['points'] ?? 0),
        ], CartLines::toOrderLines($company->id, $data['items']), null);
        if ($deliver) {
            ShipTo::remember($profile->customer, $company->id, $data['destinations'], $destinations);
        }

        return $order;
    }

    /** Null for a guest of a retail shop. A shopper whose sign-in ended is told so, instead of ordering as a guest unnoticed. */
    private function buyer(Request $request): ?CustomerProfile
    {
        $profile = $this->signedIn($request);
        abort_unless($profile || (Shop::isRetail() && $request->filled('guest')), 401, 'Please sign in to your account.');

        return $profile;
    }

    private function signedIn(Request $request): ?CustomerProfile
    {
        $account = $request->user('customer');

        return $account?->isActive() && $account->company_id === $this->context->id()
            ? CustomerProfile::query()->where('company_id', $account->company_id)->where('customer_id', $account->customer_id)->with('customer')->first() : null;
    }
}
