<?php

namespace App\Modules\Purchasing\Http\Controllers;

use App\Modules\Catalog\Models\ProductBarcode;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Inventory\Http\Controllers\StockDocumentController;
use App\Modules\Purchasing\Mail\PurchaseOrderMail;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Purchasing\Models\SupplierVariant;
use App\Modules\Purchasing\Support\OrderLineInput;
use App\Modules\Purchasing\Support\PurchaseOrderService;
use App\Modules\Settings\Models\TaxCode;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class PurchaseOrderController extends StockDocumentController
{
    protected string $viewPermission = 'purchasing.view';

    public function index(Request $request): View
    {
        $companies = $this->visibleCompanies($request);
        $filters = $request->validate([
            'status' => ['nullable', Rule::in([...array_keys(PurchaseOrder::STATUSES), 'open'])],
            'company' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:60'],
        ]);
        $term = trim($filters['q'] ?? '');

        $orders = $this->scopeToCompanies(PurchaseOrder::query(), $companies, $filters['company'] ?? null)
            ->when($filters['status'] ?? null, fn (Builder $q, $s) => $s === 'open' ? $q->whereIn('status', PurchaseOrder::OPEN) : $q->where('status', $s))
            ->when($term !== '', fn (Builder $q) => $q->where(fn ($q) => $q->where('number', 'like', '%'.addcslashes($term, '%_\\').'%')
                ->orWhereHas('supplier', fn ($s) => $s->where('name', 'like', '%'.addcslashes($term, '%_\\').'%'))))
            ->with(['supplier:id,name', 'company:id,name', 'location:id,name'])->withCount('lines')
            ->latest('id')->paginate(25)->withQueryString();

        return view('purchasing.orders.index', [
            'orders' => $orders,
            'filters' => $filters + ['status' => null, 'company' => null, 'q' => null],
            'companies' => $companies,
            'canCreate' => $request->user()->can('purchasing.create'),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('purchasing.create'), 403);
        $supplier = $request->integer('supplier') ? Supplier::query()->forCurrentCompany()->where('active', true)->find($request->integer('supplier')) : null;

        return view('purchasing.orders.form', $this->formData(null) + ['preset' => $supplier?->id]);
    }

    public function store(Request $request, PurchaseOrderService $service): RedirectResponse
    {
        abort_unless($request->user()->can('purchasing.create'), 403);
        [$data, $lines] = $this->validated($request);
        $order = $service->save($this->context->current(), null, $data, $lines, $request->user());

        return $this->afterSave($request, $order, $service);
    }

    public function show(Request $request, PurchaseOrder $order): View
    {
        $user = $request->user();
        $this->access->authorize($user, 'purchasing.view', $order->company_id);
        $order->load(['lines.variant.product', 'lines.taxCode', 'supplier', 'location', 'company', 'creator', 'approver', 'sender',
            'receipts.receiver', 'receipts.lines', 'landedCosts']);
        $can = fn (string $p) => $this->access->can($user, $p, $order->company_id);
        $mine = $order->company_id === $this->context->id();

        return view('purchasing.orders.show', [
            'order' => $order,
            'can' => [
                'edit' => $mine && $can('purchasing.create') && $order->isEditable() && ! $order->hasReceipts(),
                'submit' => $can('purchasing.create') && $order->status === 'draft',
                'approve' => $can('purchasing.approve') && $order->status === 'awaiting_approval',
                'send' => $can('purchasing.update') && in_array($order->status, ['approved', 'sent', 'partially_received'], true),
                'receive' => $can('stock.update') && in_array($order->status, PurchaseOrder::RECEIVABLE, true),
                'costs' => $mine && $can('purchasing.update') && $order->receipts->isNotEmpty(),
                'cancel' => $can('purchasing.delete') && in_array($order->status, ['draft', 'awaiting_approval', 'approved', 'sent'], true) && ! $order->hasReceipts(),
                'close' => $can('purchasing.delete') && $order->status === 'partially_received',
                'return' => $mine && $can('purchasing.update') && $order->receipts->isNotEmpty(),
                'seeCosts' => $can('products.costs'),
            ],
            'approvalLimit' => (float) $order->company->po_approval_limit,
        ]);
    }

    public function edit(Request $request, PurchaseOrder $order): View
    {
        $order->abortUnlessInCurrentCompany();
        abort_unless($request->user()->can('purchasing.create'), 403);
        $order->load(['lines.variant.product.units', 'lines.variant.barcodes']);
        abort_unless($order->isEditable() && ! $order->hasReceipts(), 403);

        return view('purchasing.orders.form', $this->formData($order) + ['preset' => $order->supplier_id]);
    }

    public function update(Request $request, PurchaseOrder $order, PurchaseOrderService $service): RedirectResponse
    {
        $order->abortUnlessInCurrentCompany();
        abort_unless($request->user()->can('purchasing.create'), 403);
        [$data, $lines] = $this->validated($request);
        $service->save($this->context->current(), $order, $data, $lines, $request->user());

        return $this->afterSave($request, $order->refresh(), $service);
    }

    public function submit(Request $request, PurchaseOrder $order, PurchaseOrderService $service): RedirectResponse
    {
        $this->access->authorize($request->user(), 'purchasing.create', $order->company_id);
        $order = $service->submit($order, $request->user());

        return to_route('purchasing.orders.show', $order)->with('status', $order->status === 'approved'
            ? "{$order->number} approved. Send it to the supplier when ready."
            : "{$order->number} is waiting for approval.");
    }

    public function approve(Request $request, PurchaseOrder $order, PurchaseOrderService $service): RedirectResponse
    {
        $this->access->authorize($request->user(), 'purchasing.approve', $order->company_id);
        $service->approve($order, $request->user());

        return to_route('purchasing.orders.show', $order)->with('status', "{$order->number} approved.");
    }

    public function reject(Request $request, PurchaseOrder $order, PurchaseOrderService $service): RedirectResponse
    {
        $this->access->authorize($request->user(), 'purchasing.approve', $order->company_id);
        $data = $request->validate(['decision_note' => ['nullable', 'string', 'max:255']]);
        $service->reject($order, $request->user(), $data['decision_note'] ?? null);

        return to_route('purchasing.orders.show', $order)->with('status', "{$order->number} sent back to draft.");
    }

    /**
     * Emails the PDF to the supplier with a copy to the person who created the order (and the sender).
     */
    public function send(Request $request, PurchaseOrder $order, PurchaseOrderService $service): RedirectResponse
    {
        $user = $request->user();
        $this->access->authorize($user, 'purchasing.update', $order->company_id);
        $data = $request->validate([
            'mode' => ['required', Rule::in(['email', 'manual'])],
            'email' => ['required_if:mode,email', 'nullable', 'email:rfc', 'max:190'],
            'message' => ['nullable', 'string', 'max:2000'],
        ], ['email.required_if' => 'Enter the supplier email address.']);

        if ($data['mode'] === 'manual') {
            $service->markSent($order, $user, null);

            return to_route('purchasing.orders.show', $order)->with('status', "{$order->number} marked as sent.");
        }

        $order->load(['company', 'supplier', 'location', 'creator', 'lines.variant.product', 'lines.taxCode']);
        $cc = collect([$order->creator?->email, $user->email])->filter()->unique()->reject(fn ($e) => strcasecmp($e, $data['email']) === 0)->values()->all();

        try {
            Mail::to($data['email'])->cc($cc)->send(new PurchaseOrderMail($order, $this->renderPdf($order)->output(), $data['message'] ?? null));
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['email' => "The email couldn't be sent. Check the mail settings, or download the PDF and send it yourself."]);
        }

        $service->markSent($order, $user, $data['email']);

        return to_route('purchasing.orders.show', $order)->with('status', "{$order->number} emailed to {$data['email']}.");
    }

    public function pdf(Request $request, PurchaseOrder $order): Response
    {
        $this->access->authorize($request->user(), 'purchasing.view', $order->company_id);
        $order->load(['company', 'supplier', 'location', 'creator', 'lines.variant.product', 'lines.taxCode']);

        return $this->renderPdf($order)->stream("{$order->number}.pdf");
    }

    public function cancel(Request $request, PurchaseOrder $order, PurchaseOrderService $service): RedirectResponse
    {
        $this->access->authorize($request->user(), 'purchasing.delete', $order->company_id);
        $service->cancel($order);

        return to_route('purchasing.orders.show', $order)->with('status', "{$order->number} cancelled.");
    }

    public function close(Request $request, PurchaseOrder $order, PurchaseOrderService $service): RedirectResponse
    {
        $this->access->authorize($request->user(), 'purchasing.delete', $order->company_id);
        $service->close($order);

        return to_route('purchasing.orders.show', $order)->with('status', "{$order->number} closed. The rest won't be received.");
    }

    /**
     * Item search for the order form: units, default tax code, and the supplier's last price and code.
     */
    public function items(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('purchasing.create'), 403);
        $data = $request->validate(['q' => ['required', 'string', 'max:100'], 'supplier_id' => ['nullable', 'integer']]);
        $companyId = $this->context->id();
        $term = trim($data['q']);

        $barcode = ProductBarcode::query()->where('company_id', $companyId)->where('code', $term)->first();
        $variants = ProductVariant::query()->where('company_id', $companyId)
            ->whereHas('product', fn ($q) => $q->where('type', 'stock')->where('active', true))
            ->when($barcode, fn ($q) => $q->whereKey($barcode->variant_id), fn ($q) => $q->where(fn ($q) => $q
                ->where('sku', 'like', addcslashes($term, '%_\\').'%')
                ->orWhereHas('product', fn ($p) => $p->where('name', 'like', '%'.addcslashes($term, '%_\\').'%'))))
            ->with('product.units')->limit(12)->get();

        $skuMatch = $barcode ? null : $variants->first(fn ($v) => strcasecmp($v->sku, $term) === 0);
        if ($skuMatch) {
            $variants = collect([$skuMatch]);
        }

        $known = ! empty($data['supplier_id'])
            ? SupplierVariant::query()->where('company_id', $companyId)->where('supplier_id', $data['supplier_id'])->whereIn('variant_id', $variants->pluck('id'))->get()->keyBy('variant_id')
            : collect();

        return response()->json([
            'exact' => $barcode !== null || $skuMatch !== null,
            'items' => $variants->map(fn (ProductVariant $v) => self::itemJson($v, $known[$v->id] ?? null, $barcode?->variant_id === $v->id ? $barcode->unit_id : null))->values(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function itemJson(ProductVariant $v, ?SupplierVariant $known = null, ?int $scannedUnit = null): array
    {
        return [
            'id' => $v->id,
            'sku' => $v->sku,
            'name' => $v->product->name.($v->options ? ' · '.implode(' / ', $v->options) : ''),
            'units' => $v->product->units->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'factor' => (int) $u->factor])->values(),
            'unit_id' => $scannedUnit ?? $known?->last_unit_id ?? $v->product->units->first()?->id,
            'tax_code_id' => $v->product->tax_code_id,
            'last_price' => $known?->last_price !== null ? (float) $known->last_price : null,
            'last_currency' => $known?->last_currency,
            'cost' => $v->initial_cost !== null ? (float) $v->initial_cost : ($v->average_cost !== null ? (float) $v->average_cost : null),
            'supplier_sku' => $known?->supplier_sku,
        ];
    }

    private function renderPdf(PurchaseOrder $order): \Barryvdh\DomPDF\PDF
    {
        $codes = SupplierVariant::query()->where('supplier_id', $order->supplier_id)->whereNotNull('supplier_sku')->pluck('supplier_sku', 'variant_id');

        return Pdf::loadView('purchasing.orders.pdf', ['order' => $order, 'supplierCodes' => $codes])->setPaper('a4');
    }

    private function afterSave(Request $request, PurchaseOrder $order, PurchaseOrderService $service): RedirectResponse
    {
        if ($request->boolean('submit')) {
            return $this->submit($request, $order, $service);
        }

        return to_route('purchasing.orders.show', $order)->with('status', "{$order->number} saved as a draft.");
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(?PurchaseOrder $order): array
    {
        $companyId = $this->context->id();
        $suppliers = Supplier::query()->forCurrentCompany()->where(fn ($q) => $q->where('active', true)->when($order, fn ($q) => $q->orWhere('id', $order->supplier_id)))
            ->orderBy('name')->get(['id', 'name', 'currency', 'email']);
        $known = $order ? SupplierVariant::query()->where('supplier_id', $order->supplier_id)->whereIn('variant_id', $order->lines->pluck('variant_id'))->get()->keyBy('variant_id') : collect();

        return [
            'order' => $order,
            'suppliers' => $suppliers,
            'locations' => $this->activeLocations(),
            'taxCodes' => TaxCode::query()->where('company_id', $companyId)->where(fn ($q) => $q->where('active', true)->when($order, fn ($q) => $q->orWhereIn('id', $order->lines->pluck('tax_code_id'))))
                ->orderBy('id')->get(['id', 'code', 'name', 'rate']),
            'lines' => $order ? $order->lines->map(fn ($l) => self::itemJson($l->variant, $known[$l->variant_id] ?? null) + [
                'unit_id' => $l->unit_id, 'quantity' => (float) $l->quantity, 'price' => (float) $l->price, 'discount_percent' => (float) $l->discount_percent, 'tax_code_id' => $l->tax_code_id,
            ])->values()->all() : [],
            'approvalLimit' => (float) $this->context->current()->po_approval_limit,
            'lastRates' => PurchaseOrder::query()->where('company_id', $companyId)->where('currency', '!=', 'AUD')->latest('id')->get(['currency', 'exchange_rate'])
                ->unique('currency')->mapWithKeys(fn ($o) => [$o->currency => (float) $o->exchange_rate])->all(),
        ];
    }

    /**
     * @return array{0: array<string, mixed>, 1: list<array<string, mixed>>}
     */
    private function validated(Request $request): array
    {
        $companyId = $this->context->id();
        $data = $request->validate([
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')->where('company_id', $companyId)],
            'location_id' => ['required', 'integer', Rule::exists('locations', 'id')],
            'exchange_rate' => ['nullable', 'numeric', 'gt:0', 'max:100000'],
            'order_date' => ['required', 'date_format:Y-m-d', 'after:2000-01-01', 'before:2100-01-01'],
            'expected_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:order_date', 'before:2100-01-01'],
            'note' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array'],
        ], ['supplier_id.required' => 'Choose a supplier.', 'lines.required' => 'Add at least one item.', 'expected_date.after_or_equal' => "The expected date can't be before the order date."]);

        $supplier = Supplier::query()->findOrFail($data['supplier_id']);
        if ($supplier->currency !== 'AUD' && empty($data['exchange_rate'])) {
            throw ValidationException::withMessages(['exchange_rate' => "Enter the estimated exchange rate (1 AUD = ? {$supplier->currency})."]);
        }

        return [[
            'supplier' => $supplier, 'location' => $this->location($data['location_id']), 'currency' => $supplier->currency,
            'exchange_rate' => (float) ($data['exchange_rate'] ?? 1), 'order_date' => $data['order_date'],
            'expected_date' => $data['expected_date'] ?? null, 'note' => $data['note'] ?? null,
        ], OrderLineInput::resolve($data['lines'], $companyId)];
    }
}
