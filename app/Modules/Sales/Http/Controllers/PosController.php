<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Models\ProductBarcode;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Customers\Models\Customer;
use App\Modules\Inventory\Models\Location;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\Payment;
use App\Modules\Sales\Models\PaymentGateway;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Support\OrderPricer;
use App\Modules\Sales\Support\PosService;
use App\Modules\Sales\Support\PriceLines;
use App\Support\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PosController extends Controller
{
    public function __construct(private readonly CompanyContext $context, private readonly PosService $service, private readonly OrderPricer $pricer) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('pos.view'), 403);
        $locations = Location::query()->forCompany($this->context->id())->where('active', true)->orderBy('name')->get(['id', 'code', 'name', 'type']);

        return view('sales.pos.index', [
            'locations' => $locations,
            'canSell' => $request->user()->can('pos.create'),
            'counter' => PaymentGateway::counter($this->context->current()),
            'recent' => SalesOrder::query()->forCurrentCompany()->where('channel', 'pos')->latest('id')->limit(8)->get(['id', 'number', 'total', 'created_at']),
        ]);
    }

    public function items(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('pos.create'), 403);
        $data = $request->validate(['q' => ['required', 'string', 'max:100'], 'location_id' => ['required', 'integer']]);
        $term = trim($data['q']);
        $companyId = $this->context->id();
        $like = addcslashes($term, '%_\\');
        $location = Location::query()->forCompany($companyId)->findOrFail($data['location_id']);

        $barcode = ProductBarcode::query()->where('company_id', $companyId)->where('code', $term)->first();
        $variants = ProductVariant::query()->where('company_id', $companyId)
            ->whereHas('product', fn ($q) => $q->where('active', true)->where('type', 'stock'))
            ->when($barcode, fn ($q) => $q->whereKey($barcode->variant_id), fn ($q) => $q->where(fn ($q) => $q
                ->where('sku', 'like', $like.'%')->orWhereHas('product', fn ($p) => $p->where('name', 'like', '%'.$like.'%'))))
            ->with(['product.units', 'product.taxCode'])->orderBy('sku')->limit(12)->get();

        $here = StockLevel::query()->where('location_id', $location->id)->whereIn('variant_id', $variants->modelKeys())->pluck('quantity', 'variant_id');

        return response()->json([
            'exact' => $barcode !== null || ($variants->count() === 1 && strcasecmp($variants[0]->sku, $term) === 0),
            'items' => $variants->map(fn ($v) => PriceLines::item($v) + [
                'available' => (float) ($here[$v->id] ?? 0),
                'unit_id' => $barcode && $barcode->variant_id === $v->id && $barcode->unit_id ? (string) $barcode->unit_id : '',
            ])->values(),
        ]);
    }

    public function preview(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('pos.create'), 403);
        $data = $this->validated($request);
        $priced = $this->pricer->price($this->context->current(), null, $data['lines']);

        return response()->json(['lines' => collect($priced['lines'])->map(fn ($l) => collect($l)->only(['unit_price', 'total', 'price_note'])->all()), 'subtotal' => $priced['subtotal'], 'gst' => $priced['gst'], 'total' => $priced['total']]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('pos.create'), 403);
        $data = $this->validated($request, true);
        $company = $this->context->current();
        $location = Location::query()->forCompany($company->id)->findOrFail($data['location_id']);
        $customer = ($data['customer_id'] ?? null) ? Customer::query()->findOrFail($data['customer_id']) : null;

        $sale = $this->service->sell($company, $location, $data['lines'], $data['tenders'], $customer, $request->user());

        return response()->json([
            'number' => $sale['order']->number, 'total' => (float) $sale['order']->total, 'change' => $sale['change'],
            'receipt' => route('pos.receipt', $sale['order']),
        ]);
    }

    public function receipt(Request $request, SalesOrder $order): View
    {
        abort_unless($request->user()->can('pos.view'), 403);
        $order->abortUnlessInCurrentCompany();
        abort_unless($order->channel === 'pos', 404);
        $invoice = Invoice::query()->where('sales_order_id', $order->id)->with(['lines', 'allocations'])->firstOrFail();
        $payments = Payment::query()->where('reference', $order->number)->where('company_id', $order->company_id)->get();

        return view('sales.pos.receipt', ['order' => $order, 'invoice' => $invoice, 'payments' => $payments, 'company' => $this->context->current(), 'methods' => Payment::METHODS]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, bool $paying = false): array
    {
        return $request->validate([
            'location_id' => [$paying ? 'required' : 'nullable', 'integer'],
            'customer_id' => ['nullable', 'integer'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.variant_id' => ['required', 'integer'],
            'lines.*.unit_id' => ['nullable', 'integer'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:100000'],
            'tenders' => [$paying ? 'required' : 'prohibited', 'array', 'min:1', 'max:4'],
            'tenders.*.method' => ['required', Rule::in(['cash', 'card', 'bank_transfer', 'payid', 'square'])],
            'tenders.*.amount' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'tenders.*.online_payment' => ['nullable', 'string', 'max:26'],
        ]);
    }
}
