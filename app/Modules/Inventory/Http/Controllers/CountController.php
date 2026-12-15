<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Modules\Catalog\Models\ProductCategory;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Inventory\Models\StockBatch;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\StockCountLine;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Support\CountService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CountController extends StockDocumentController
{
    public function index(Request $request): View
    {
        $companies = $this->visibleCompanies($request);
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(array_keys(StockCount::STATUSES))],
            'company' => ['nullable', 'integer'],
        ]);

        $counts = $this->scopeToCompanies(StockCount::query(), $companies, $filters['company'] ?? null)
            ->when($filters['status'] ?? null, fn (Builder $q, $s) => $q->where('status', $s))
            ->with(['location:id,name', 'company:id,name', 'category:id,name', 'creator:id,name'])->withCount('lines')
            ->latest('id')->paginate(25)->withQueryString();

        return view('stock.counts.index', [
            'counts' => $counts,
            'filters' => $filters + ['status' => null, 'company' => null],
            'companies' => $companies,
            'canCreate' => $request->user()->can('stock.create'),
            'locations' => $this->activeLocations(),
            'categories' => ProductCategory::query()->forCurrentCompany()->whereNull('parent_id')->orderBy('name')->pluck('name', 'id')->all(),
        ]);
    }

    public function store(Request $request, CountService $service): RedirectResponse
    {
        abort_unless($request->user()->can('stock.create'), 403);
        $data = $request->validate([
            'location_id' => ['required', 'integer', Rule::exists('locations', 'id')],
            'category_id' => ['nullable', 'integer', Rule::exists('product_categories', 'id')->where('company_id', $this->context->id())],
            'opening' => ['boolean'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $count = $service->start($this->context->current(), $this->location($data['location_id']),
            isset($data['category_id']) ? ProductCategory::query()->find($data['category_id']) : null, (bool) ($data['opening'] ?? false), $data['note'] ?? null);

        return to_route('stock.counts.show', $count)->with('status', "{$count->number} started. Scan or search items to count them.");
    }

    public function show(Request $request, StockCount $count, CountService $service): View
    {
        $this->access->authorize($request->user(), 'stock.view', $count->company_id);
        $count->load(['location', 'company', 'category', 'creator', 'decider', 'adjustment']);
        $lines = $count->lines()->with(['variant.product.units', 'batch', 'counter:id,name'])->get();
        $canApprove = $this->access->can($request->user(), 'stock.approve', $count->company_id);
        $reviewing = $count->status !== 'counting';

        // Items with stock at the location (in the counted category) that nobody has counted.
        $missing = $reviewing ? StockLevel::query()->where('location_id', $count->location_id)->where('company_id', $count->company_id)->where('quantity', '!=', 0)
            ->whereNotIn('variant_id', $lines->pluck('variant_id'))
            ->when($count->category_id, fn (Builder $q) => $q->whereHas('variant.product', fn ($p) => $p->whereIn('category_id', $service->categoryIds($count))))
            ->with('variant.product.units')->limit(200)->get() : collect();

        return view('stock.counts.show', [
            'count' => $count,
            'lines' => $lines,
            'missing' => $missing,
            'canCount' => $count->status === 'counting' && $this->access->can($request->user(), 'stock.create', $count->company_id),
            'canApprove' => $canApprove,
            // Counting is blind: quantities on hand show once the count is submitted, and only to approvers.
            'showSystem' => $reviewing && ($canApprove || $count->status === 'approved'),
            'canSeeCosts' => $this->access->can($request->user(), 'products.costs', $count->company_id),
        ]);
    }

    public function record(Request $request, StockCount $count, CountService $service): JsonResponse
    {
        $this->access->authorize($request->user(), 'stock.create', $count->company_id);
        $data = $request->validate([
            'variant_id' => ['required', 'integer', Rule::exists('product_variants', 'id')->where('company_id', $count->company_id)],
            'quantity' => ['required', 'numeric', 'decimal:0,3', 'min:-999999', 'max:999999'],
            'mode' => ['required', Rule::in(['add', 'set'])],
            'batch_id' => ['nullable', 'integer', Rule::exists('stock_batches', 'id')->where('company_id', $count->company_id)],
            'batch_number' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9._\/-]+$/'],
            'expiry_date' => ['nullable', 'date_format:Y-m-d', 'after:2000-01-01', 'before:2100-01-01'],
        ]);

        $variant = ProductVariant::query()->with('product')->findOrFail($data['variant_id']);
        $batch = null;
        if ($variant->product->track_expiry) {
            $batch = ! empty($data['batch_id'])
                ? StockBatch::query()->where('variant_id', $variant->id)->findOrFail($data['batch_id'])
                : (! empty($data['expiry_date']) ? StockBatch::resolve($variant, $data['batch_number'] ?? null, $data['expiry_date']) : null);
        }

        $line = $service->record($count, $variant, $batch, (float) $data['quantity'], $data['mode'] === 'add', $request->user());

        return response()->json(['line' => $this->lineJson($line->load(['variant.product.units', 'batch', 'counter:id,name']))]);
    }

    public function removeLine(Request $request, StockCount $count, StockCountLine $line, CountService $service): RedirectResponse|JsonResponse
    {
        $this->access->authorize($request->user(), 'stock.create', $count->company_id);
        $service->removeLine($count, $line);

        return $request->expectsJson() ? response()->json(['ok' => true]) : to_route('stock.counts.show', $count);
    }

    public function submit(Request $request, StockCount $count, CountService $service): RedirectResponse
    {
        $this->access->authorize($request->user(), 'stock.create', $count->company_id);
        $service->submit($count);

        return to_route('stock.counts.show', $count)->with('status', "{$count->number} submitted for approval.");
    }

    public function reopen(Request $request, StockCount $count, CountService $service): RedirectResponse
    {
        $this->access->authorize($request->user(), 'stock.approve', $count->company_id);
        $service->reopen($count);

        return to_route('stock.counts.show', $count)->with('status', "{$count->number} is open for counting again.");
    }

    public function approve(Request $request, StockCount $count, CountService $service): RedirectResponse
    {
        $this->access->authorize($request->user(), 'stock.approve', $count->company_id);
        $adjustment = $service->approve($count, $request->user());

        return to_route('stock.counts.show', $count)->with('status', $adjustment ? "Approved. Stock updated by {$adjustment->number}." : 'Approved. No differences.');
    }

    public function cancel(Request $request, StockCount $count, CountService $service): RedirectResponse
    {
        $this->access->authorize($request->user(), 'stock.create', $count->company_id);
        $service->cancel($count);

        return to_route('stock.counts.show', $count)->with('status', "{$count->number} cancelled.");
    }

    /**
     * @return array<string, mixed>
     */
    public static function lineJson(StockCountLine $line): array
    {
        return [
            'id' => $line->id,
            'variant_id' => $line->variant_id,
            'sku' => $line->variant->sku,
            'name' => $line->variant->product->name.($line->variant->options ? ' · '.implode(' / ', $line->variant->options) : ''),
            'unit' => $line->variant->product->units->first()?->name,
            'batch' => $line->batch?->label(),
            'counted' => (float) $line->counted_quantity,
            'by' => $line->counter?->name,
            'at' => $line->counted_at?->format('g:i a'),
            'delete_url' => route('stock.counts.lines.destroy', [$line->count_id, $line->id]),
        ];
    }
}
