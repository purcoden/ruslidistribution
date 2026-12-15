<?php

namespace App\Modules\Store\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Models\ProductBarcode;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Support\CreditCheck;
use App\Modules\Sales\Support\PriceResolver;
use App\Modules\Sales\Support\SalesOrderService;
use App\Support\CompanyContext;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Everything here is scoped to the signed-in account's own customer. Prices always come from the server.
 */
class StoreController extends Controller
{
    public function __construct(private readonly CompanyContext $context, private readonly SalesOrderService $orders, private readonly PriceResolver $prices) {}

    public function home(Request $request): View
    {
        $account = $request->user('customer');
        $profile = $this->profile($request);
        $company = $this->context->current();

        return view('store.catalogue', [
            'customer' => $account->customer->load('addresses'),
            'credit' => CreditCheck::position($profile, $company),
            'held' => $profile->status === 'hold',
            'minDate' => today()->addDay()->toDateString(),
            'urls' => ['items' => route('store.items'), 'preview' => route('store.preview'), 'checkout' => route('store.checkout')],
        ]);
    }

    public function items(Request $request): JsonResponse
    {
        $term = trim((string) $request->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? '');
        $profile = $this->profile($request);
        $like = addcslashes($term, '%_\\');
        $barcode = $term !== '' ? ProductBarcode::query()->where('company_id', $this->context->id())->where('code', $term)->first() : null;

        $variants = ProductVariant::query()->where('company_id', $this->context->id())
            ->whereHas('product', fn ($q) => $q->where('active', true)->where('type', 'stock'))
            ->when($barcode, fn ($q) => $q->whereKey($barcode->variant_id), fn ($q) => $q->when($term !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('sku', 'like', $like.'%')->orWhereHas('product', fn ($p) => $p->where('name', 'like', '%'.$like.'%')))))
            ->with('product.units')->orderBy('sku')->limit(30)->get();

        return response()->json(['items' => $variants->map(function (ProductVariant $v) use ($profile) {
            $units = $v->product->units->sortBy('factor')->values();

            return [
                'variant_id' => $v->id, 'sku' => $v->sku,
                'name' => $v->product->name.($v->options ? ' · '.implode(' / ', $v->options) : ''),
                'units' => $units->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'factor' => (int) $u->factor, 'price' => $this->prices->quote($v, $u, $profile)->price])->all(),
            ];
        })->values()]);
    }

    public function preview(Request $request): JsonResponse
    {
        $profile = $this->profile($request);
        $data = $this->validated($request);
        $preview = $this->orders->preview($this->context->current(), $profile->customer, $data['lines']);

        return response()->json([
            'lines' => collect($preview['lines'])->map(fn ($l) => ['unit_price' => $l['unit_price'], 'total' => $l['total']])->values(),
            'subtotal' => $preview['subtotal'], 'gst' => $preview['gst'], 'total' => $preview['total'],
            'refuse' => $preview['refuse'], 'held' => $preview['approval'] !== [],
        ]);
    }

    public function checkout(Request $request): JsonResponse
    {
        $profile = $this->profile($request);
        $data = $this->validated($request) + $request->validate([
            'delivery_date' => ['nullable', 'date', 'after_or_equal:tomorrow'],
            'address_id' => ['required', 'integer', Rule::exists('customer_addresses', 'id')->where('customer_id', $profile->customer_id)],
            'customer_reference' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $order = $this->orders->save($this->context->current(), null, [
            'customer' => $profile->customer, 'delivery_date' => $data['delivery_date'] ?? null, 'address_id' => $data['address_id'],
            'delivery_instructions' => null, 'customer_reference' => $data['customer_reference'] ?? null, 'notes' => $data['notes'] ?? null, 'channel' => 'web',
        ], $data['lines'], null);

        return response()->json(['number' => $order->number, 'status' => $order->statusLabel(), 'url' => route('store.orders.show', $order)]);
    }

    public function orders(Request $request): View
    {
        $orders = SalesOrder::query()->forCurrentCompany()->where('customer_id', $request->user('customer')->customer_id)->latest('id')->paginate(20);

        return view('store.orders', ['orders' => $orders]);
    }

    public function order(Request $request, SalesOrder $order): View
    {
        $this->owns($request, $order->customer_id, $order->company_id);
        $order->load('lines');

        return view('store.order', ['order' => $order, 'invoices' => Invoice::query()->where('sales_order_id', $order->id)->where('type', 'invoice')->get()]);
    }

    public function invoices(Request $request): View
    {
        $invoices = Invoice::query()->forCurrentCompany()->where('customer_id', $request->user('customer')->customer_id)->where('type', 'invoice')->latest('id')->paginate(20);

        return view('store.invoices', ['invoices' => $invoices]);
    }

    public function invoicePdf(Request $request, Invoice $invoice)
    {
        $this->owns($request, $invoice->customer_id, $invoice->company_id);
        $invoice->load(['lines', 'customer', 'original']);

        return Pdf::loadView('sales.invoices.pdf', ['invoice' => $invoice, 'company' => $this->context->current()])->setPaper('a4')->stream('Tax invoice '.$invoice->number.'.pdf');
    }

    private function owns(Request $request, ?int $customerId, int $companyId): void
    {
        abort_unless($customerId === $request->user('customer')->customer_id && $companyId === $this->context->id(), 404);
    }

    private function profile(Request $request): CustomerProfile
    {
        return CustomerProfile::query()->where('company_id', $this->context->id())->where('customer_id', $request->user('customer')->customer_id)->with('customer')->firstOrFail();
    }

    /**
     * Only item, unit and quantity are accepted from the browser.
     *
     * @return array{lines: list<array<string, mixed>>}
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.variant_id' => ['required', 'integer'],
            'lines.*.unit_id' => ['nullable', 'integer'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:100000'],
        ]);
    }
}
