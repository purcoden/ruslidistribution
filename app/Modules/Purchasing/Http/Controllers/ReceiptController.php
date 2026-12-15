<?php

namespace App\Modules\Purchasing\Http\Controllers;

use App\Modules\Inventory\Http\Controllers\StockDocumentController;
use App\Modules\Inventory\Models\BatchLevel;
use App\Modules\Purchasing\Models\GoodsReceipt;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Support\ReceiptService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReceiptController extends StockDocumentController
{
    protected string $viewPermission = 'purchasing.view';

    /**
     * Orders waiting for goods (for the warehouse) and recent receipts, across the companies the user can see.
     */
    public function index(Request $request): View
    {
        $companies = $this->visibleCompanies($request);
        $company = $request->integer('company') ?: null;

        return view('purchasing.receipts.index', [
            'waiting' => $this->scopeToCompanies(PurchaseOrder::query(), $companies, $company)->whereIn('status', PurchaseOrder::RECEIVABLE)
                ->with(['supplier:id,name', 'company:id,name', 'location:id,name'])->orderByRaw('expected_date IS NULL')->orderBy('expected_date')->limit(100)->get(),
            'receipts' => $this->scopeToCompanies(GoodsReceipt::query(), $companies, $company)
                ->with(['order:id,number,supplier_id', 'order.supplier:id,name', 'company:id,name', 'receiver:id,name'])->withCount('lines')
                ->latest('id')->paginate(25)->withQueryString(),
            'companies' => $companies,
            'company' => $company,
            'canReceive' => fn (int $companyId) => $this->access->can($request->user(), 'stock.update', $companyId),
        ]);
    }

    public function create(Request $request, PurchaseOrder $order): View
    {
        $this->authorizeReceiving($request, $order);
        abort_unless(in_array($order->status, PurchaseOrder::RECEIVABLE, true), 403);
        $order->load(['lines.variant.product.units', 'lines.variant.barcodes', 'supplier', 'location', 'company']);

        $batches = BatchLevel::query()->where('location_id', $order->location_id)->where('quantity', '>', 0)
            ->whereHas('batch', fn ($q) => $q->whereIn('variant_id', $order->lines->pluck('variant_id')))->with('batch')->get()
            ->groupBy(fn ($l) => $l->batch->variant_id);

        return view('purchasing.receipts.form', [
            'order' => $order,
            'lines' => $order->lines->filter(fn ($l) => $l->remaining() > 0)->map(fn ($l) => [
                'id' => $l->id, 'sku' => $l->variant->sku,
                'name' => $l->variant->product->name.($l->variant->options ? ' · '.implode(' / ', $l->variant->options) : ''),
                'unit' => $l->unit_name, 'factor' => $l->unit_factor, 'remaining' => $l->remaining(), 'tracked' => (bool) $l->variant->product->track_expiry,
                // Barcodes of the unit ordered count as 1; a barcode of another unit counts in proportion (6 Pcs = 0.25 of a carton of 24).
                'barcodes' => $l->variant->barcodes->mapWithKeys(fn ($b) => [$b->code => round(($l->variant->product->units->firstWhere('id', $b->unit_id)?->factor ?? 1) / $l->unit_factor, 4)]),
                'batches' => collect($batches[$l->variant_id] ?? [])->map(fn ($b) => ['id' => $b->batch_id, 'label' => $b->batch->label()])->values(),
                'quantity' => '', 'batch_id' => '', 'batch_number' => '', 'expiry_date' => '',
            ])->values(),
        ]);
    }

    public function store(Request $request, PurchaseOrder $order, ReceiptService $service): RedirectResponse
    {
        $this->authorizeReceiving($request, $order);
        $data = $request->validate([
            'received' => ['required', 'array', 'max:300'],
            'received.*.quantity' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:9999999'],
            'received.*.batch_id' => ['nullable', 'integer'],
            'received.*.batch_number' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9._\/-]+$/'],
            'received.*.expiry_date' => ['nullable', 'date_format:Y-m-d', 'after:2000-01-01', 'before:2100-01-01'],
            'exchange_rate' => ['nullable', 'numeric', 'gt:0', 'max:100000'],
            'delivery_note' => ['nullable', 'string', 'max:60'],
            'supplier_invoice' => ['nullable', 'string', 'max:60'],
            'note' => ['nullable', 'string', 'max:2000'],
            'damage_note' => ['nullable', 'string', 'max:2000'],
            'photo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
        ], ['received.*.batch_number.regex' => 'Batch numbers use letters, numbers, dots, dashes and slashes.']);

        $photo = $request->file('photo')?->store("receipts/{$order->company_id}", 'local');

        try {
            $receipt = $service->receive($order, $data['received'], [
                'exchange_rate' => isset($data['exchange_rate']) ? (float) $data['exchange_rate'] : null,
                'delivery_note' => $data['delivery_note'] ?? null, 'supplier_invoice' => $data['supplier_invoice'] ?? null,
                'note' => $data['note'] ?? null, 'damage_note' => $data['damage_note'] ?? null, 'photo_path' => $photo,
            ], $request->user());
        } catch (\Throwable $e) {
            $photo && Storage::disk('local')->delete($photo);
            throw $e;
        }

        return to_route('purchasing.receipts.show', $receipt)->with('status', "{$receipt->number} posted. Stock updated.");
    }

    public function show(Request $request, GoodsReceipt $receipt): View
    {
        $this->access->authorize($request->user(), 'purchasing.view', $receipt->company_id);
        $receipt->load(['lines.variant.product', 'lines.batch', 'lines.orderLine', 'order.supplier', 'location', 'company', 'receiver']);

        return view('purchasing.receipts.show', [
            'receipt' => $receipt,
            'canSeeCosts' => $this->access->can($request->user(), 'products.costs', $receipt->company_id),
        ]);
    }

    /**
     * The delivery note photo is private: only people who can see the receipt can open it.
     */
    public function photo(Request $request, GoodsReceipt $receipt): StreamedResponse
    {
        $this->access->authorize($request->user(), 'purchasing.view', $receipt->company_id);
        abort_unless($receipt->photo_path && Storage::disk('local')->exists($receipt->photo_path), 404);

        return Storage::disk('local')->response($receipt->photo_path, "{$receipt->number}.".pathinfo($receipt->photo_path, PATHINFO_EXTENSION));
    }

    private function authorizeReceiving(Request $request, PurchaseOrder $order): void
    {
        $this->access->authorize($request->user(), 'purchasing.view', $order->company_id);
        $this->access->authorize($request->user(), 'stock.update', $order->company_id);
    }
}
