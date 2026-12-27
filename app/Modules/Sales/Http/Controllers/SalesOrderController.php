<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Models\ProductBarcode;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Sales\Models\DeliveryNote;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Support\Availability;
use App\Modules\Sales\Support\CreditCheck;
use App\Modules\Sales\Support\OrderProgress;
use App\Modules\Sales\Support\PriceLines;
use App\Modules\Sales\Support\SalesOrderService;
use App\Support\CompanyContext;
use App\Support\Enums\AustralianState;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SalesOrderController extends Controller
{
    public function __construct(private readonly CompanyContext $context, private readonly SalesOrderService $service) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('orders.view'), 403);
        $filters = $request->validate([
            'status' => ['nullable', Rule::in([...array_keys(SalesOrder::STATUSES), 'open'])],
            'q' => ['nullable', 'string', 'max:60'],
        ]);
        $term = trim($filters['q'] ?? '');

        $orders = SalesOrder::query()->forCurrentCompany()
            ->when($filters['status'] ?? null, fn (Builder $q, $s) => $s === 'open' ? $q->whereIn('status', SalesOrder::OPEN) : $q->where('status', $s))
            ->when($term !== '', fn (Builder $q) => $q->where(fn ($q) => $q->where('number', 'like', '%'.addcslashes($term, '%_\\').'%')
                ->orWhere('customer_reference', 'like', '%'.addcslashes($term, '%_\\').'%')
                ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', '%'.addcslashes($term, '%_\\').'%'))))
            ->with(['customer:id,name', 'lines', 'deliveryNotes', 'payments.allocations', 'invoices'])->latest('id')->paginate(25)->withQueryString();

        return view('sales.orders.index', [
            'orders' => $orders,
            'progress' => $orders->getCollection()->mapWithKeys(fn ($o) => [$o->id => OrderProgress::of($o, $this->context->current())]),
            'companies' => collect([$this->context->current()]),
            'filters' => $filters + ['status' => null, 'q' => null, 'company' => null],
            'waiting' => SalesOrder::query()->forCurrentCompany()->where('status', 'pending')->count(),
            'canCreate' => $request->user()->can('orders.create'),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('orders.create'), 403);
        $customer = $request->integer('customer') ? $this->customerOf($request->integer('customer')) : null;

        return view('sales.orders.form', ['order' => null, 'preset' => $customer ? $this->customerJson($customer) : null, 'lines' => []]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('orders.create'), 403);
        [$data, $lines] = $this->validated($request);
        $order = $this->service->save($this->context->current(), null, $data, $lines, $request->user());

        return $this->after($order, 'saved');
    }

    public function show(Request $request, SalesOrder $order): View
    {
        abort_unless($request->user()->can('orders.view'), 403);
        $order->abortUnlessInCurrentCompany()->load(['lines.variant:id,product_id,photo_id', 'destinations', 'customer', 'creator:id,name', 'decider:id,name', 'payments.allocations', 'invoices', 'deliveryNotes', 'refunds']);
        $user = $request->user();

        return view('sales.orders.show', [
            'order' => $order,
            'progress' => $progress = OrderProgress::of($order, $this->context->current()),
            'photos' => $progress ? OrderProgress::photos($order) : [],
            'notes' => DeliveryNote::query()->where('sales_order_id', $order->id)->with('invoice:id,delivery_note_id,number,total')->orderBy('id')->get(),
            'profile' => CustomerProfile::query()->where('company_id', $order->company_id)->where('customer_id', $order->customer_id)->first(),
            'can' => [
                'pay' => $order->isOpen() && $order->customer_id && $order->outstanding() > 0 && $user->can('invoices.create'),
                'refund' => $order->invoices->isNotEmpty() && $user->can('invoices.create'),
                'edit' => $order->isEditable() && $user->can('orders.update'),
                'decide' => $order->status === 'pending' && $user->can('orders.approve'),
                'dispatch' => $order->status === 'confirmed' && $user->can('deliveries.create'),
                'move' => OrderProgress::movable($order) && $user->can('deliveries.create'),
                'deliver' => $user->can('deliveries.create'),
                'cancel' => $order->isOpen() && $order->lines->sum('shipped_base') == 0 && $user->can('orders.delete'),
            ],
        ]);
    }

    public function edit(Request $request, SalesOrder $order): View
    {
        abort_unless($request->user()->can('orders.update'), 403);
        $order->abortUnlessInCurrentCompany()->load(['lines.variant.product.units', 'destinations', 'customer']);
        abort_unless($order->isEditable(), 403);

        $availability = Availability::for($order->company_id, $order->lines->pluck('variant_id')->all(), $order->id);

        return view('sales.orders.form', [
            'order' => $order,
            'preset' => $this->customerJson($order->customer, $order),
            'lines' => $order->lines->map(fn ($l) => PriceLines::item($l->variant) + [
                'unit_id' => $l->unit_id ? (string) $l->unit_id : '', 'quantity' => (float) $l->quantity, 'price' => (float) $l->unit_price,
                'destination' => $l->destination_id, 'edited' => $l->price_source === 'manual', 'available' => $availability[$l->variant_id]['available'], 'note' => '',
            ])->values()->all(),
        ]);
    }

    public function update(Request $request, SalesOrder $order): RedirectResponse
    {
        abort_unless($request->user()->can('orders.update'), 403);
        $order->abortUnlessInCurrentCompany();
        [$data, $lines] = $this->validated($request, $order->destinations()->exists());
        $order = $this->service->save($this->context->current(), $order, $data, $lines, $request->user());

        return $this->after($order, 'changed');
    }

    /**
     * Live prices, credit and approval for the form. Nothing is saved.
     */
    public function preview(Request $request): JsonResponse
    {
        abort_unless($request->user()->canAny(['orders.create', 'orders.update']), 403);
        $request->validate([
            'customer_id' => ['required', 'integer'],
            'order_id' => ['nullable', 'integer'],
            'lines' => ['present', 'array', 'max:200'],
            'address_id' => ['nullable', 'integer'],
            'destinations' => ['nullable', 'array', 'list', 'max:20'],
            'destinations.*.suburb' => ['nullable', 'string', 'max:100'],
            'destinations.*.postcode' => ['nullable', 'string', 'max:10'],
        ]);

        $customer = $this->customerOf($request->integer('customer_id'));
        $lines = collect($request->input('lines', []))->filter(fn ($l) => ! empty($l['variant_id']) && (float) ($l['quantity'] ?? 0) > 0)->values()->all();
        $exceptId = $request->integer('order_id') ?: null;

        if ($lines === []) {
            $profile = CustomerProfile::query()->where('company_id', $this->context->id())->where('customer_id', $customer->id)->firstOrFail();

            return response()->json(['lines' => [], 'subtotal' => 0, 'gst' => 0, 'total' => 0, 'approval' => [], 'warnings' => [], 'refuse' => null, 'credit' => CreditCheck::position($profile, $this->context->current(), $exceptId)]);
        }

        return response()->json($this->service->preview($this->context->current(), $customer, $lines, $exceptId, [
            'places' => SalesOrderService::places($customer, $request->input('destinations') ?? [], $request->integer('address_id') ?: null),
        ]));
    }

    public function customers(Request $request): JsonResponse
    {
        abort_unless($request->user()->canAny(['orders.create', 'orders.update']), 403);
        $term = trim($request->validate(['q' => ['required', 'string', 'max:80']])['q']);
        $like = '%'.addcslashes($term, '%_\\').'%';

        $customers = Customer::query()
            ->whereHas('profile', fn ($p) => $p->where('company_id', $this->context->id()))
            ->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('abn', 'like', $like)
                ->orWhereHas('profile', fn ($p) => $p->where('company_id', $this->context->id())->where('code', 'like', $like)))
            ->orderBy('name')->limit(10)->get();

        return response()->json(['customers' => $customers->map(fn ($c) => $this->customerJson($c))->values()]);
    }

    public function items(Request $request): JsonResponse
    {
        abort_unless($request->user()->canAny(['orders.create', 'orders.update']), 403);
        $term = trim($request->validate(['q' => ['required', 'string', 'max:100']])['q']);
        $companyId = $this->context->id();
        $like = addcslashes($term, '%_\\');

        $barcode = ProductBarcode::query()->where('company_id', $companyId)->where('code', $term)->first();
        $variants = ProductVariant::query()->where('company_id', $companyId)
            ->whereHas('product', fn ($q) => $q->where('active', true)->where('type', 'stock'))
            ->when($barcode, fn ($q) => $q->whereKey($barcode->variant_id), fn ($q) => $q->where(fn ($q) => $q
                ->where('sku', 'like', $like.'%')->orWhereHas('product', fn ($p) => $p->where('name', 'like', '%'.$like.'%'))))
            ->with('product.units')->orderBy('sku')->limit(12)->get();

        $availability = Availability::for($companyId, $variants->modelKeys());
        $barcodeUnit = $barcode?->unit_id;

        return response()->json([
            'exact' => $barcode !== null || ($variants->count() === 1 && strcasecmp($variants[0]->sku, $term) === 0),
            'items' => $variants->map(fn ($v) => PriceLines::item($v) + ['available' => $availability[$v->id]['available'], 'unit_id' => $barcode && $barcode->variant_id === $v->id && $barcodeUnit ? (string) $barcodeUnit : ''])->values(),
        ]);
    }

    public function approve(Request $request, SalesOrder $order): RedirectResponse
    {
        abort_unless($request->user()->can('orders.approve'), 403);
        $order->abortUnlessInCurrentCompany();
        $order = $this->service->approve($order, $request->user(), $this->note($request));

        return to_route('sales.orders.show', $order)->with('status', "{$order->number} approved.");
    }

    public function reject(Request $request, SalesOrder $order): RedirectResponse
    {
        abort_unless($request->user()->can('orders.approve'), 403);
        $order->abortUnlessInCurrentCompany();
        $order = $this->service->reject($order, $request->user(), $this->note($request));

        return to_route('sales.orders.show', $order)->with('status', "{$order->number} rejected.");
    }

    public function cancel(Request $request, SalesOrder $order): RedirectResponse
    {
        abort_unless($request->user()->can('orders.delete'), 403);
        $order->abortUnlessInCurrentCompany();
        $order = $this->service->cancel($order, $request->user(), $this->note($request));

        return to_route('sales.orders.show', $order)->with('status', "{$order->number} cancelled.");
    }

    public function progress(Request $request, SalesOrder $order): RedirectResponse
    {
        abort_unless($request->user()->can('deliveries.create'), 403);
        $order->abortUnlessInCurrentCompany();
        $step = $request->validate(['step' => ['required', Rule::in(OrderProgress::BY_HAND)]])['step'];
        $order = $this->service->progress($order, $step);

        return to_route('sales.orders.show', $order)->with('status', $order->number.': '.mb_strtolower(OrderProgress::of($order, $this->context->current())['label']).'.');
    }

    public function pdf(Request $request, SalesOrder $order)
    {
        abort_unless($request->user()->can('orders.view'), 403);
        $order->abortUnlessInCurrentCompany()->load(['lines', 'destinations', 'customer', 'creator:id,name']);

        return Pdf::loadView('sales.orders.pdf', ['order' => $order, 'company' => $this->context->current()])->setPaper('a4')
            ->stream("Order {$order->number}.pdf");
    }

    /**
     * @return array{0: array<string, mixed>, 1: list<array<string, mixed>>}
     */
    private function validated(Request $request, bool $hasDestinations = false): array
    {
        $data = $request->validate([
            'customer_id' => ['required', 'integer'],
            'address_id' => ['nullable', 'integer'],
            'delivery_date' => ['nullable', 'date', 'after_or_equal:today'],
            'delivery_instructions' => ['nullable', 'string', 'max:300'],
            'customer_reference' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.variant_id' => ['required', 'integer'],
            'lines.*.unit_id' => ['nullable', 'integer'],
            'lines.*.quantity' => ['required', 'numeric', 'decimal:0,3', 'gt:0', 'max:999999'],
            'lines.*.price' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999'],
        ] + ($hasDestinations ? [
            'lines.*.destination' => ['required', 'integer', 'min:0'],
            'destinations' => ['required', 'array', 'list', 'min:1', 'max:20'],
            'destinations.*.recipient' => ['required', 'string', 'max:120'],
            'destinations.*.phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9 +()\-]+$/'],
            'destinations.*.email' => ['nullable', 'email', 'max:190'],
            'destinations.*.address_line' => ['required', 'string', 'max:190'],
            'destinations.*.suburb' => ['required', 'string', 'max:100'],
            'destinations.*.state' => ['required', Rule::enum(AustralianState::class)],
            'destinations.*.postcode' => ['required', 'digits:4'],
            'destinations.*.instructions' => ['nullable', 'string', 'max:255'],
        ] : []), [
            'destinations.*.recipient.required' => 'Who receives the delivery?',
            'destinations.*.address_line.required' => 'Please enter the street address.',
            'destinations.*.postcode.digits' => 'An Australian postcode has 4 digits.',
            'customer_id.required' => 'Choose a customer.',
            'delivery_date.after_or_equal' => 'The delivery date can’t be in the past.',
            'lines.required' => 'Add at least one item.',
            'lines.min' => 'Add at least one item.',
            'lines.*.quantity.required' => 'Enter a quantity on every line.',
            'lines.*.quantity.gt' => 'Quantities must be above 0.',
            'lines.*.quantity.decimal' => 'Use up to 3 decimal places.',
        ]);

        $customer = $this->customerOf((int) $data['customer_id']);

        return [[
            'customer' => $customer, 'address_id' => $data['address_id'] ?? null, 'delivery_date' => $data['delivery_date'] ?? null,
            'delivery_instructions' => $data['delivery_instructions'] ?? null, 'customer_reference' => $data['customer_reference'] ?? null, 'notes' => $data['notes'] ?? null,
        ] + ($hasDestinations ? ['destinations' => $data['destinations']] : []), $data['lines']];
    }

    private function after(SalesOrder $order, string $verb): RedirectResponse
    {
        $message = "{$order->number} {$verb}.".($order->status === 'pending' ? ' It is waiting for approval: '.$order->approval_reason.'.' : '')
            .($order->warnings ? ' Note: '.implode('; ', $order->warnings).'.' : '');

        return to_route('sales.orders.show', $order)->with('status', $message);
    }

    private function note(Request $request): ?string
    {
        return $request->validate(['note' => ['nullable', 'string', 'max:300']])['note'] ?? null;
    }

    private function customerOf(int $id): Customer
    {
        return Customer::query()->whereHas('profile', fn ($p) => $p->where('company_id', $this->context->id()))->findOrFail($id);
    }

    /**
     * @return array<string, mixed>
     */
    private function customerJson(Customer $customer, ?SalesOrder $order = null): array
    {
        $profile = CustomerProfile::query()->where('company_id', $this->context->id())->where('customer_id', $customer->id)->with(['priceLevel', 'paymentTerm'])->firstOrFail();
        $position = CreditCheck::position($profile, $this->context->current(), $order?->id);

        return [
            'id' => $customer->id, 'name' => $customer->name, 'code' => $profile->code, 'status' => $profile->status,
            'level' => $profile->priceLevel?->name,
            'addresses' => $customer->addresses()->get()->map(fn ($a) => ['id' => $a->id, 'label' => ($a->label ?: $a->recipient).' · '.$a->oneLine(), 'default' => (bool) $a->is_default])->values()->all(),
            'credit' => $position,
            'order' => $order ? [
                'id' => $order->id, 'address_id' => $this->addressIdOf($customer, $order->delivery_address), 'delivery_date' => $order->delivery_date?->toDateString(),
                'delivery_instructions' => $order->delivery_instructions, 'customer_reference' => $order->customer_reference, 'notes' => $order->notes,
            ] : null,
        ];
    }

    private function addressIdOf(Customer $customer, ?string $snapshot): ?int
    {
        if (! $snapshot) {
            return null;
        }

        return $customer->addresses()->get()->first(fn ($a) => str_ends_with($snapshot, $a->oneLine()))?->id;
    }
}
