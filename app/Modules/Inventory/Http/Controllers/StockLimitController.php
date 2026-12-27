<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Catalog\Models\ProductCategory;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Inventory\Models\Location;
use App\Modules\Inventory\Models\VariantLocation;
use App\Modules\Inventory\Support\StockAlerts;
use App\Support\CompanyContext;
use App\Support\Enums\ActivityEvent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Minimum and maximum stock of many items at once, per location.
 */
class StockLimitController extends Controller
{
    public function __construct(private readonly CompanyContext $context, private readonly ActivityLogger $logger) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('stock.view'), 403);
        $filters = $request->validate([
            'location' => ['nullable', 'integer'], 'q' => ['nullable', 'string', 'max:100'], 'category' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(['unset', 'low', 'over'])],
        ]) + ['location' => null, 'q' => null, 'category' => null, 'status' => null];
        $companyId = $this->context->id();
        $locations = Location::options($companyId);
        $locationId = isset($locations[(int) $filters['location']]) ? (int) $filters['location'] : array_key_first($locations);

        $variants = $this->items((int) $companyId, $filters['category'])
            ->select('product_variants.*', 'vl.min_quantity', 'vl.max_quantity', DB::raw('COALESCE(s.quantity, 0) as on_hand'))
            ->leftJoin('variant_locations as vl', fn ($j) => $j->on('vl.variant_id', '=', 'product_variants.id')->where('vl.location_id', $locationId))
            ->leftJoin('stock_levels as s', fn ($j) => $j->on('s.variant_id', '=', 'product_variants.id')->where('s.location_id', $locationId))
            ->when(trim((string) $filters['q']) !== '', function (Builder $q) use ($filters) {
                $term = addcslashes(trim($filters['q']), '%_\\');
                $q->where(fn ($q) => $q->where('p.name', 'like', "%{$term}%")->orWhere('product_variants.sku', 'like', "{$term}%"));
            })
            ->when($filters['status'] === 'unset', fn (Builder $q) => $q->whereNull('vl.min_quantity')->whereNull('vl.max_quantity'))
            ->when($filters['status'] === 'low', fn (Builder $q) => $q->whereRaw('COALESCE(s.quantity, 0) < vl.min_quantity'))
            ->when($filters['status'] === 'over', fn (Builder $q) => $q->whereRaw('COALESCE(s.quantity, 0) > vl.max_quantity'))
            ->with('product.units')->orderBy('p.name')->orderBy('product_variants.sort')->orderBy('product_variants.id')
            ->paginate(40)->withQueryString();

        return view('stock.limits', [
            'variants' => $variants, 'filters' => $filters, 'locations' => $locations, 'locationId' => $locationId,
            'categories' => ProductCategory::options(), 'canUpdate' => $request->user()->can('stock.update'),
        ]);
    }

    public function update(Request $request, Location $location): RedirectResponse
    {
        $this->authorizeFor($request, $location);
        $companyId = (int) $this->context->id();
        $number = ['nullable', 'numeric', 'decimal:0,3', 'max:999999'];
        $data = $request->validate([
            'limits' => ['required', 'array', 'max:100'],
            'limits.*.min' => [...$number, 'min:0'],
            'limits.*.max' => [...$number, 'gt:0'],
        ], [], ['limits.*.min' => 'minimum', 'limits.*.max' => 'maximum']);

        $errors = [];
        foreach ($data['limits'] as $id => $row) {
            if (isset($row['min'], $row['max']) && (float) $row['max'] < (float) $row['min']) {
                $errors["limits.{$id}.max"] = 'The maximum can’t be less than the minimum.';
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $known = $this->items($companyId)->whereIn('product_variants.id', array_keys($data['limits']))->pluck('product_variants.id');
        DB::transaction(function () use ($known, $data, $companyId, $location) {
            $existing = VariantLocation::query()->where('location_id', $location->id)->whereIn('variant_id', $known)->get()->keyBy('variant_id');
            foreach ($known as $id) {
                $values = ['min_quantity' => $data['limits'][$id]['min'] ?? null, 'max_quantity' => $data['limits'][$id]['max'] ?? null];
                if ($row = $existing->get($id)) {
                    $row->update($values);
                } elseif (array_filter($values, fn ($v) => $v !== null)) {
                    VariantLocation::query()->create($values + ['company_id' => $companyId, 'variant_id' => $id, 'location_id' => $location->id]);
                }
            }
        });
        $this->logger->log(ActivityEvent::StockSettingsChanged, "Changed minimum and maximum stock of {$known->count()} ".Str::plural('item', $known->count())." at {$location->name}.");
        StockAlerts::queue($companyId);

        return back()->with('status', "Limits for {$location->name} saved.");
    }

    /**
     * One minimum and maximum for every item (or category) that has neither yet.
     */
    public function fill(Request $request, Location $location): RedirectResponse
    {
        $this->authorizeFor($request, $location);
        $companyId = (int) $this->context->id();
        $data = $request->validate([
            'min' => ['required', 'numeric', 'decimal:0,3', 'min:0', 'max:999999'],
            'max' => ['nullable', 'numeric', 'decimal:0,3', 'gt:0', 'gte:min', 'max:999999'],
            'fill_category' => ['nullable', 'integer', Rule::exists('product_categories', 'id')->where('company_id', $companyId)],
        ], ['max.gte' => 'The maximum can’t be less than the minimum.'], ['min' => 'minimum', 'max' => 'maximum', 'fill_category' => 'category']);

        $limited = VariantLocation::query()->where('location_id', $location->id)->where(fn ($q) => $q->whereNotNull('min_quantity')->orWhereNotNull('max_quantity'))->select('variant_id');
        $ids = $this->items($companyId, $data['fill_category'] ?? null)->whereNotIn('product_variants.id', $limited)->pluck('product_variants.id');
        foreach ($ids->chunk(500) as $chunk) {
            VariantLocation::query()->upsert(
                $chunk->map(fn ($id) => ['company_id' => $companyId, 'variant_id' => $id, 'location_id' => $location->id, 'min_quantity' => $data['min'], 'max_quantity' => $data['max'] ?? null])->values()->all(),
                ['variant_id', 'location_id'], ['min_quantity', 'max_quantity'],
            );
        }
        if ($ids->isNotEmpty()) {
            $this->logger->log(ActivityEvent::StockSettingsChanged, "Set minimum {$data['min']}".(isset($data['max']) ? " and maximum {$data['max']}" : '')." for {$ids->count()} ".Str::plural('item', $ids->count())." without limits at {$location->name}.");
            StockAlerts::queue($companyId);
        }

        return back()->with('status', $ids->isEmpty() ? 'Every item already has limits. Nothing changed.' : "Limits set for {$ids->count()} ".Str::plural('item', $ids->count()).'.');
    }

    private function authorizeFor(Request $request, Location $location): void
    {
        abort_unless($request->user()->can('stock.update'), 403);
        abort_unless($location->servesCompany((int) $this->context->id()), 404);
    }

    /**
     * @return Builder<ProductVariant>
     */
    private function items(int $companyId, int|string|null $category = null): Builder
    {
        return ProductVariant::query()->join('products as p', 'p.id', '=', 'product_variants.product_id')
            ->where('product_variants.company_id', $companyId)->where('p.type', 'stock')->where('p.active', true)
            ->when($category, fn (Builder $q, $id) => $q->where(fn ($q) => $q->where('p.category_id', $id)
                ->orWhereIn('p.category_id', ProductCategory::query()->select('id')->where('parent_id', $id))));
    }
}
