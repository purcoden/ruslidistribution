<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Modules\Inventory\Models\Location;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Inventory\Support\StockLineInput;
use App\Modules\Inventory\Support\TransferService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TransferController extends StockDocumentController
{
    public function index(Request $request): View
    {
        $companies = $this->visibleCompanies($request);
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(array_keys(StockTransfer::STATUSES))],
            'company' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:40'],
        ]);

        $transfers = $this->scopeToCompanies(StockTransfer::query(), $companies, $filters['company'] ?? null)
            ->when($filters['status'] ?? null, fn (Builder $q, $s) => $q->where('status', $s))
            ->when($filters['q'] ?? null, fn (Builder $q, $t) => $q->where('number', 'like', '%'.addcslashes($t, '%_\\').'%'))
            ->with(['from:id,name', 'to:id,name', 'company:id,name', 'creator:id,name'])->withCount('lines')
            ->latest('id')->paginate(25)->withQueryString();

        return view('stock.transfers.index', [
            'transfers' => $transfers,
            'filters' => $filters + ['status' => null, 'company' => null, 'q' => null],
            'companies' => $companies,
            'canCreate' => $request->user()->can('stock.create'),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('stock.create'), 403);

        return view('stock.transfers.form', ['transfer' => null, 'locations' => $this->activeLocations(), 'lines' => []]);
    }

    public function store(Request $request, TransferService $service): RedirectResponse
    {
        abort_unless($request->user()->can('stock.create'), 403);
        $transfer = $service->saveDraft($this->context->current(), null, ...$this->validated($request, $this->context->id()));

        return $this->afterSave($request, $transfer, $service);
    }

    public function show(Request $request, StockTransfer $transfer): View
    {
        $this->access->authorize($request->user(), 'stock.view', $transfer->company_id);
        $transfer->load(['lines.variant.product.units', 'lines.batch', 'from', 'to', 'company', 'creator', 'sender', 'receiver']);

        return view('stock.transfers.show', [
            'transfer' => $transfer,
            'canEdit' => $transfer->status === 'draft' && $this->access->can($request->user(), 'stock.create', $transfer->company_id),
            'canMove' => $this->access->can($request->user(), 'stock.update', $transfer->company_id),
            'canSeeCosts' => $this->access->can($request->user(), 'products.costs', $transfer->company_id),
        ]);
    }

    public function edit(Request $request, StockTransfer $transfer): View
    {
        $transfer->abortUnlessInCurrentCompany();
        abort_unless($request->user()->can('stock.create') && $transfer->status === 'draft', 403);
        $transfer->load(['lines.variant.product.units', 'lines.batch']);

        return view('stock.transfers.form', [
            'transfer' => $transfer,
            'locations' => $this->activeLocations(),
            'lines' => $transfer->lines->map(fn ($l) => [
                'variant_id' => $l->variant_id, 'sku' => $l->variant->sku, 'name' => $l->variant->product->name.($l->variant->options ? ' · '.implode(' / ', $l->variant->options) : ''),
                'unit' => $l->variant->product->units->first()?->name, 'tracked' => (bool) $l->variant->product->track_expiry,
                'quantity' => (float) $l->quantity, 'batch_id' => $l->batch_id, 'batches' => $l->batch ? [['id' => $l->batch_id, 'label' => $l->batch->label(), 'quantity' => null]] : [],
            ])->all(),
        ]);
    }

    public function update(Request $request, StockTransfer $transfer, TransferService $service): RedirectResponse
    {
        $transfer->abortUnlessInCurrentCompany();
        abort_unless($request->user()->can('stock.create'), 403);
        $service->saveDraft($this->context->current(), $transfer, ...$this->validated($request, $transfer->company_id));

        return $this->afterSave($request, $transfer, $service);
    }

    public function send(Request $request, StockTransfer $transfer, TransferService $service): RedirectResponse
    {
        $this->access->authorize($request->user(), 'stock.update', $transfer->company_id);
        $service->send($transfer);

        return to_route('stock.transfers.show', $transfer)->with('status', "{$transfer->number} sent. Stock has left the origin.");
    }

    public function receive(Request $request, StockTransfer $transfer, TransferService $service): RedirectResponse
    {
        $this->access->authorize($request->user(), 'stock.update', $transfer->company_id);
        $data = $request->validate([
            'received' => ['nullable', 'array'],
            'received.*' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:999999'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $service->receive($transfer, array_map(fn ($v) => $v ?? 0, $data['received'] ?? []), $data['note'] ?? null);

        return to_route('stock.transfers.show', $transfer)->with('status', "{$transfer->number} received.");
    }

    public function cancel(Request $request, StockTransfer $transfer, TransferService $service): RedirectResponse
    {
        $this->access->authorize($request->user(), 'stock.create', $transfer->company_id);
        $service->cancel($transfer);

        return to_route('stock.transfers.show', $transfer)->with('status', "{$transfer->number} cancelled.");
    }

    private function afterSave(Request $request, StockTransfer $transfer, TransferService $service): RedirectResponse
    {
        if ($request->boolean('send_now') && $request->user()->can('stock.update')) {
            $service->send($transfer);

            return to_route('stock.transfers.show', $transfer)->with('status', "{$transfer->number} sent.");
        }

        return to_route('stock.transfers.show', $transfer)->with('status', "{$transfer->number} saved as a draft.");
    }

    /**
     * @return array{0: Location, 1: Location, 2: ?string, 3: array}
     */
    private function validated(Request $request, int $companyId): array
    {
        $data = $request->validate([
            'from_location_id' => ['required', 'integer', Rule::exists('locations', 'id')],
            'to_location_id' => ['required', 'integer', Rule::exists('locations', 'id'), 'different:from_location_id'],
            'note' => ['nullable', 'string', 'max:1000'],
            'lines' => ['required', 'array'],
        ], ['to_location_id.different' => 'Choose two different locations.', 'lines.required' => 'Add at least one item.']);

        return [$this->location($data['from_location_id']), $this->location($data['to_location_id']), $data['note'] ?? null, StockLineInput::resolve($data['lines'], $companyId)];
    }
}
