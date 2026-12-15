<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Models\ProductBarcode;
use App\Modules\Catalog\Models\ProductCategory;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Inventory\Models\BatchLevel;
use App\Modules\Inventory\Models\Bin;
use App\Modules\Inventory\Models\Location;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\VariantLocation;
use App\Support\CompanyAccess;
use App\Support\CompanyContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Stock list, stock card, expiry list and item lookup. Lists show every company the user may see stock of.
 */
class StockController extends Controller
{
    public function __construct(private readonly CompanyContext $context, private readonly CompanyAccess $access) {}

    public function index(Request $request): View
    {
        $companies = $this->access->companiesWith($request->user(), 'stock.view');
        abort_if($companies->isEmpty(), 403);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'company' => ['nullable', 'integer', Rule::in($companies->pluck('id'))],
            'location' => ['nullable', 'integer'],
            'category' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(['in', 'low', 'out', 'expiring'])],
        ]);
        $term = trim($filters['q'] ?? '');
        $companyIds = isset($filters['company']) ? [(int) $filters['company']] : $companies->pluck('id')->all();
        $soon = now()->addDays(30)->toDateString();

        $levels = StockLevel::query()
            ->select('stock_levels.*', 'vl.min_quantity', 'b.code as bin_code')
            ->join('product_variants as v', 'v.id', '=', 'stock_levels.variant_id')
            ->join('products as p', 'p.id', '=', 'v.product_id')
            ->leftJoin('variant_locations as vl', fn ($j) => $j->on('vl.variant_id', '=', 'stock_levels.variant_id')->on('vl.location_id', '=', 'stock_levels.location_id'))
            ->leftJoin('bins as b', 'b.id', '=', 'vl.bin_id')
            ->whereIn('stock_levels.company_id', $companyIds)
            ->when($filters['location'] ?? null, fn (Builder $q, $id) => $q->where('stock_levels.location_id', $id))
            ->when($filters['category'] ?? null, fn (Builder $q, $id) => $q->where('stock_levels.company_id', $this->context->id())
                ->where(fn ($q) => $q->where('p.category_id', $id)->orWhereIn('p.category_id', ProductCategory::query()->select('id')->where('parent_id', $id))))
            ->when($term !== '', fn (Builder $q) => $q->where(fn ($q) => $q->where('p.name', 'like', '%'.addcslashes($term, '%_\\').'%')
                ->orWhere('v.sku', 'like', addcslashes($term, '%_\\').'%')
                ->orWhereIn('v.id', ProductBarcode::query()->select('variant_id')->where('code', $term))))
            ->when(($filters['status'] ?? null) === 'in', fn (Builder $q) => $q->where('stock_levels.quantity', '>', 0))
            ->when(($filters['status'] ?? null) === 'out', fn (Builder $q) => $q->where('stock_levels.quantity', '<=', 0))
            ->when(($filters['status'] ?? null) === 'low', fn (Builder $q) => $q->whereNotNull('vl.min_quantity')->whereColumn('stock_levels.quantity', '<', 'vl.min_quantity'))
            ->when(($filters['status'] ?? null) === 'expiring', fn (Builder $q) => $q->whereExists(fn ($e) => $e->from('batch_levels as bl')
                ->join('stock_batches as sb', 'sb.id', '=', 'bl.batch_id')
                ->whereColumn('sb.variant_id', 'stock_levels.variant_id')->whereColumn('bl.location_id', 'stock_levels.location_id')
                ->where('bl.quantity', '>', 0)->where('sb.expiry_date', '<=', $soon)))
            ->with(['variant.product.units', 'variant.product.mainPhoto', 'location', 'variant.company:id,name,code'])
            ->orderBy('p.name')->orderBy('v.sort')->orderBy('stock_levels.location_id')
            ->paginate(30)
            ->withQueryString();

        $expiring = BatchLevel::query()->whereIn('location_id', $levels->pluck('location_id')->unique())
            ->where('quantity', '>', 0)
            ->join('stock_batches as sb', 'sb.id', '=', 'batch_levels.batch_id')
            ->whereIn('sb.variant_id', $levels->pluck('variant_id')->unique())
            ->whereNotNull('sb.expiry_date')
            ->selectRaw('sb.variant_id, batch_levels.location_id, MIN(sb.expiry_date) as first_expiry')
            ->groupBy('sb.variant_id', 'batch_levels.location_id')
            ->get()
            ->mapWithKeys(fn ($r) => ["{$r->variant_id}:{$r->location_id}" => $r->first_expiry]);

        return view('stock.index', [
            'levels' => $levels,
            'expiring' => $expiring,
            'filters' => $filters + ['q' => null, 'company' => null, 'location' => null, 'category' => null, 'status' => null],
            'companies' => $companies,
            'locations' => Location::query()->where('active', true)->whereHas('companies', fn ($q) => $q->whereIn('companies.id', $companies->pluck('id')))->orderBy('name')->pluck('name', 'id')->all(),
            'categories' => ProductCategory::options(),
            'soon' => $soon,
            'canSeeCosts' => fn (int $companyId) => $this->access->can($request->user(), 'products.costs', $companyId),
        ]);
    }

    /**
     * Stock card: every movement of one SKU with a running balance per location, plus bin and minimum per location.
     */
    public function card(Request $request, ProductVariant $variant): View
    {
        $this->access->authorize($request->user(), 'stock.view', $variant->company_id);
        $variant->load(['product.units', 'company']);

        $filters = $request->validate(['location' => ['nullable', 'integer']]);
        $movements = StockMovement::query()->where('variant_id', $variant->id)
            ->when($filters['location'] ?? null, fn (Builder $q, $id) => $q->where('location_id', $id))
            ->with(['location:id,name', 'batch', 'user:id,name'])
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString();

        $locations = Location::query()->forCompany($variant->company_id)->with('bins')->get();
        $levels = StockLevel::query()->where('variant_id', $variant->id)->pluck('quantity', 'location_id');
        $settings = VariantLocation::query()->where('variant_id', $variant->id)->get()->keyBy('location_id');
        $batches = BatchLevel::query()->where('quantity', '>', 0)->whereHas('batch', fn ($q) => $q->where('variant_id', $variant->id))
            ->with(['batch', 'location:id,name'])->get()->sortBy(fn ($l) => $l->batch->expiry_date?->timestamp ?? PHP_INT_MAX);

        return view('stock.card', [
            'variant' => $variant,
            'unit' => $variant->product->units->first()?->name ?? 'units',
            'movements' => $movements,
            'locations' => $locations,
            'levels' => $levels,
            'settings' => $settings,
            'batches' => $batches,
            'filters' => $filters + ['location' => null],
            'canSeeCosts' => $this->access->can($request->user(), 'products.costs', $variant->company_id),
            'canUpdate' => $this->access->can($request->user(), 'stock.update', $variant->company_id),
        ]);
    }

    /**
     * Default bin and minimum stock of a SKU at a location.
     */
    public function updateSettings(Request $request, ProductVariant $variant, Location $location): RedirectResponse
    {
        $this->access->authorize($request->user(), 'stock.update', $variant->company_id);
        abort_unless($location->servesCompany($variant->company_id), 404);

        $data = $request->validate([
            'bin_id' => ['nullable', 'integer', Rule::exists('bins', 'id')->where('location_id', $location->id)],
            'min_quantity' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:999999'],
        ]);

        VariantLocation::query()->updateOrCreate(
            ['variant_id' => $variant->id, 'location_id' => $location->id],
            ['company_id' => $variant->company_id, 'bin_id' => $data['bin_id'] ?? null, 'min_quantity' => $data['min_quantity'] ?? null],
        );

        return to_route('stock.card', $variant)->with('status', "Settings for {$location->name} saved.");
    }

    /**
     * Batches that expire within 30, 60 or 90 days (or have expired), across the user's companies.
     */
    public function expiry(Request $request): View
    {
        $companies = $this->access->companiesWith($request->user(), 'stock.view');
        abort_if($companies->isEmpty(), 403);
        $days = in_array((int) $request->query('days'), [30, 60, 90], true) ? (int) $request->query('days') : 30;

        $rows = BatchLevel::query()->where('batch_levels.quantity', '>', 0)
            ->join('stock_batches as sb', 'sb.id', '=', 'batch_levels.batch_id')
            ->whereIn('sb.company_id', $companies->pluck('id'))
            ->whereNotNull('sb.expiry_date')
            ->where('sb.expiry_date', '<=', now()->addDays($days)->toDateString())
            ->select('batch_levels.*')
            ->with(['batch.variant.product.units', 'batch.variant.company:id,name', 'location:id,name'])
            ->orderBy('sb.expiry_date')
            ->paginate(50)
            ->withQueryString();

        return view('stock.expiry', ['rows' => $rows, 'days' => $days, 'multiCompany' => $companies->count() > 1]);
    }

    /**
     * Finds SKUs of a company by barcode (exact) or by name/SKU, for document lines and counting.
     * A barcode of a pack unit (e.g. Carton = 24) returns that factor, so one scan adds 24.
     */
    public function lookup(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['required', 'string', 'max:100'],
            'company_id' => ['nullable', 'integer'],
            'location_id' => ['nullable', 'integer'],
            'blind' => ['nullable', 'boolean'],
        ]);
        $companyId = (int) ($data['company_id'] ?? $this->context->id());
        $this->access->authorize($request->user(), 'stock.view', $companyId);
        $term = trim($data['q']);
        $blind = (bool) ($data['blind'] ?? false);

        $barcode = ProductBarcode::query()->where('company_id', $companyId)->where('code', $term)->with('unit')->first();
        $variants = ProductVariant::query()->where('company_id', $companyId)
            ->whereHas('product', fn ($q) => $q->where('type', 'stock')->where('active', true))
            ->when($barcode, fn ($q) => $q->whereKey($barcode->variant_id), fn ($q) => $q->where(fn ($q) => $q
                ->where('sku', 'like', addcslashes($term, '%_\\').'%')
                ->orWhereHas('product', fn ($p) => $p->where('name', 'like', '%'.addcslashes($term, '%_\\').'%'))))
            ->with(['product.units'])
            ->limit(12)->get();

        // A SKU typed in full counts as exact, like a barcode.
        $skuMatch = $barcode ? null : $variants->first(fn (ProductVariant $v) => strcasecmp($v->sku, $term) === 0);
        if ($skuMatch) {
            $variants = collect([$skuMatch]);
        }

        $locationId = $data['location_id'] ?? null;
        $onHand = $locationId && ! $blind ? StockLevel::query()->where('location_id', $locationId)->whereIn('variant_id', $variants->pluck('id'))->pluck('quantity', 'variant_id') : collect();
        $batches = $locationId ? BatchLevel::query()->where('location_id', $locationId)->where('quantity', '>', 0)
            ->whereHas('batch', fn ($q) => $q->whereIn('variant_id', $variants->pluck('id')))->with('batch')->get()
            ->groupBy(fn ($l) => $l->batch->variant_id) : collect();

        return response()->json([
            'exact' => $barcode !== null || $skuMatch !== null,
            'items' => $variants->map(fn (ProductVariant $v) => [
                'id' => $v->id,
                'sku' => $v->sku,
                'name' => $v->product->name.($v->options ? ' · '.implode(' / ', $v->options) : ''),
                'unit' => $v->product->units->first()?->name ?? 'units',
                'tracked' => (bool) $v->product->track_expiry,
                'factor' => $barcode && $barcode->variant_id === $v->id ? (int) ($barcode->unit?->factor ?? 1) : 1,
                'pack' => $barcode && $barcode->variant_id === $v->id && ($barcode->unit?->factor ?? 1) > 1 ? $barcode->unit->name : null,
                'on_hand' => $blind ? null : (float) ($onHand[$v->id] ?? 0),
                'batches' => collect($batches[$v->id] ?? [])->sortBy(fn ($l) => $l->batch->expiry_date?->timestamp ?? PHP_INT_MAX)->map(fn ($l) => [
                    'id' => $l->batch_id,
                    'label' => $l->batch->label(),
                    'quantity' => $blind ? null : (float) $l->quantity,
                ])->values(),
            ])->values(),
        ]);
    }
}
