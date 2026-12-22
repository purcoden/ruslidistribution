<?php

namespace App\Modules\Store\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Support\CheckoutPricer;
use App\Modules\Sales\Support\SalesOrderService;
use App\Modules\Store\Http\Controllers\Api\Concerns\UsesCustomer;
use App\Modules\Store\Support\CartLines;
use App\Modules\Store\Support\StorefrontPresenter;
use App\Support\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Prices the basket and places the order. The browser sends only items, units and quantities.
 */
class CartController extends Controller
{
    use UsesCustomer;

    public function __construct(private readonly CompanyContext $context, private readonly SalesOrderService $orders) {}

    public function quote(Request $request): JsonResponse
    {
        $profile = $this->profile($request);
        $data = $request->validate(CartLines::rules() + [
            'promoCode' => ['nullable', 'string', 'max:30'],
            'deliveryMethod' => ['nullable', Rule::in(array_keys(CheckoutPricer::DELIVERY_METHODS))],
        ]);
        $lines = CartLines::toOrderLines($this->context->id(), $data['items']);
        $preview = $this->orders->preview($this->context->current(), $profile->customer, $lines, null, [
            'promo_code' => $data['promoCode'] ?? null, 'delivery_method' => $data['deliveryMethod'] ?? 'delivery',
        ]);

        return response()->json(CartLines::totals($preview, $data['items']) + [
            'refuse' => $preview['refuse'],
            'needsApproval' => $preview['approval'] !== [],
            'warnings' => $preview['warnings'],
        ]);
    }

    public function checkout(Request $request): JsonResponse
    {
        $profile = $this->profile($request);
        $company = $this->context->current();
        $data = $request->validate(CartLines::rules() + [
            'promoCode' => ['nullable', 'string', 'max:30'],
            'deliveryMethod' => ['required', Rule::in(array_keys(CheckoutPricer::DELIVERY_METHODS))],
            'paymentMethod' => ['required', Rule::in(array_keys(StorefrontPresenter::paymentMethods($this->orders, $company, $profile)))],
            'addressId' => ['nullable', 'integer', Rule::exists('customer_addresses', 'id')->where('customer_id', $profile->customer_id)->where('company_id', $company->id)],
            // A delivery goes to a saved address or to one typed at checkout.
            'address' => [Rule::requiredIf(fn () => $request->input('deliveryMethod') === 'delivery' && ! $request->filled('addressId')), 'nullable', 'string', 'max:250'],
            'phone' => ['nullable', 'string', 'max:30'],
            'deliveryDate' => ['nullable', 'date', 'after_or_equal:tomorrow'],
            'reference' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $order = $this->orders->save($company, null, [
            'customer' => $profile->customer,
            'delivery_date' => $data['deliveryDate'] ?? null,
            'address_id' => $data['deliveryMethod'] === 'delivery' ? ($data['addressId'] ?? null) : null,
            'delivery_address_text' => $data['deliveryMethod'] === 'delivery' && empty($data['addressId']) ? ($data['address'] ?? null) : null,
            'delivery_instructions' => ($data['phone'] ?? null) ? 'Contact '.$data['phone'] : null,
            'customer_reference' => $data['reference'] ?? null,
            'notes' => $data['notes'] ?? null,
            'channel' => 'web',
            'delivery_method' => $data['deliveryMethod'],
            'payment_method' => $data['paymentMethod'],
            'promo_code' => $data['promoCode'] ?? null,
        ], CartLines::toOrderLines($company->id, $data['items']), null);

        return response()->json(['order' => StorefrontPresenter::order($order->fresh(), Invoice::query()->whereRaw('0 = 1')->get(), StorefrontPresenter::tier($profile))]);
    }
}
