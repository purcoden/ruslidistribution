<?php

namespace App\Modules\Catalog\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Catalog\Http\Requests\SaveProductRequest;
use App\Modules\Catalog\Models\Brand;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductBarcode;
use App\Modules\Catalog\Models\ProductCategory;
use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Catalog\Support\ProductSaver;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Sales\Models\PriceBreak;
use App\Modules\Sales\Models\PriceLevel;
use App\Modules\Sales\Support\PriceQuote;
use App\Modules\Sales\Support\PriceResolver;
use App\Support\CompanyContext;
use App\Support\Enums\ActivityEvent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly ActivityLogger $logger,
    ) {}

    public function index(Request $request): View|RedirectResponse
    {
        abort_unless($request->user()->can('products.view'), 403);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'integer'],
            'brand' => ['nullable', 'integer'],
            'supplier' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:active,archived,all'],
            'type' => ['nullable', 'in:stock,service'],
        ]);
        $term = trim($filters['q'] ?? '');
        $canSeeSuppliers = $request->user()->can('suppliers.view');
        $supplierId = $canSeeSuppliers ? ($filters['supplier'] ?? null) : null;

        // A scanned barcode goes straight to its product.
        if ($term !== '' && ! $request->has('page')) {
            $match = ProductBarcode::query()->where('company_id', $this->context->id())->where('code', $term)->with('variant')->first();

            if ($match) {
                return to_route('products.show', $match->variant->product_id);
            }
        }

        $status = $filters['status'] ?? 'active';
        $products = Product::query()->forCurrentCompany()
            ->with(['mainPhoto', 'brand:id,name', 'supplier:id,name', 'category.parent', 'variants:id,product_id,sku,price'])
            ->when($status !== 'all', fn (Builder $q) => $q->where('active', $status === 'active'))
            ->when($filters['type'] ?? null, fn (Builder $q, string $type) => $q->where('type', $type))
            ->when($filters['brand'] ?? null, fn (Builder $q, int $brand) => $q->where('brand_id', $brand))
            ->when($supplierId, fn (Builder $q, int $supplier) => $q->where('supplier_id', $supplier))
            ->when($filters['category'] ?? null, fn (Builder $q, int $category) => $q->where(fn (Builder $q) => $q
                ->where('category_id', $category)
                ->orWhereIn('category_id', ProductCategory::query()->select('id')->where('parent_id', $category))))
            ->when($term !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('name', 'like', '%'.$this->escapeLike($term).'%')
                ->orWhereHas('variants', fn (Builder $v) => $v->where('sku', 'like', $this->escapeLike($term).'%'))))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        return view('products.index', [
            'products' => $products,
            'filters' => ['q' => $filters['q'] ?? null, 'category' => $filters['category'] ?? null, 'brand' => $filters['brand'] ?? null, 'supplier' => $supplierId, 'status' => $filters['status'] ?? null, 'type' => $filters['type'] ?? null],
            'categories' => ProductCategory::options(),
            'brands' => Brand::options(),
            'suppliers' => $canSeeSuppliers ? Supplier::options($this->context->id(), $supplierId) : null,
            'priceNote' => $this->priceNote(),
            'canCreate' => $request->user()->can('products.create'),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('products.create'), 403);

        $source = $request->filled('from')
            ? Product::query()->with(['variants.barcodes', 'units'])->findOrFail($request->integer('from'))->abortUnlessInCurrentCompany()
            : null;

        return view('products.form', $this->formData($source, duplicate: true));
    }

    public function store(SaveProductRequest $request, ProductSaver $saver): RedirectResponse
    {
        $product = $saver->save($this->context->current(), null, $request->validated(), $request->file('photos', []), $request->user()->can('products.costs'));

        return to_route('products.show', $product)->with('status', "{$product->name} added.");
    }

    public function show(Request $request, Product $product): View
    {
        abort_unless($request->user()->can('products.view'), 403);
        $product->abortUnlessInCurrentCompany()->load(['photos', 'units', 'variants.barcodes', 'variants.photo', 'brand', 'supplier', 'category.parent', 'taxCode']);

        return view('products.show', [
            'product' => $product,
            'priceNote' => $this->priceNote(),
            'canSeeCosts' => $request->user()->can('products.costs'),
            'stock' => $request->user()->can('stock.view')
                ? StockLevel::query()->whereIn('variant_id', $product->variants->pluck('id'))->where('quantity', '!=', 0)
                    ->with('location:id,name')->get()->groupBy('variant_id')
                : null,
            'levelPrices' => $request->user()->can('pricing.view') ? $this->levelPrices($product) : null,
            'priceBreaks' => $request->user()->can('pricing.view') && $product->type === 'stock'
                ? PriceBreak::query()->whereIn('variant_id', $product->variants->modelKeys())->orderBy('variant_id')->orderBy('unit_id')->orderBy('min_quantity')->get()
                : null,
            'canPrice' => $request->user()->can('pricing.update'),
        ]);
    }

    /**
     * Selling price per active level, for each item and unit.
     *
     * @return array{levels: Collection<int, PriceLevel>, rows: list<array{variant: ProductVariant, unit: ProductUnit, base: float, prices: array<int, PriceQuote>}>}|null
     */
    private function levelPrices(Product $product): ?array
    {
        $levels = PriceLevel::query()->where('company_id', $product->company_id)->where('active', true)->orderBy('sort')->orderBy('id')->get();
        if ($levels->isEmpty()) {
            return null;
        }

        // Prices look at the product's sale, so each variant needs its product.
        $product->variants->each->setRelation('product', $product);
        $resolver = (new PriceResolver)->preload($levels->modelKeys(), $product->variants->modelKeys());
        $rows = [];
        foreach ($product->variants as $variant) {
            foreach ($product->units as $unit) {
                $prices = [];
                foreach ($levels as $level) {
                    $prices[$level->id] = $resolver->forLevel($variant, $unit, $level);
                }
                $rows[] = ['variant' => $variant, 'unit' => $unit, 'base' => round((float) $variant->price * $unit->factor, 2), 'prices' => $prices];
            }
        }

        return ['levels' => $levels, 'rows' => $rows];
    }

    public function edit(Request $request, Product $product): View
    {
        abort_unless($request->user()->can('products.update'), 403);
        $product->abortUnlessInCurrentCompany()->load(['variants.barcodes', 'units', 'photos']);

        return view('products.form', $this->formData($product));
    }

    public function update(SaveProductRequest $request, Product $product, ProductSaver $saver): RedirectResponse
    {
        $product->abortUnlessInCurrentCompany();
        $saver->save($this->context->current(), $product, $request->validated(), $request->file('photos', []), $request->user()->can('products.costs'));

        return to_route('products.show', $product)->with('status', "{$product->name} saved.");
    }

    public function archive(Request $request, Product $product): RedirectResponse
    {
        abort_unless($request->user()->can('products.delete'), 403);
        $product->abortUnlessInCurrentCompany()->update(['active' => false]);
        $this->logger->log(ActivityEvent::ProductArchived, "Archived product {$product->name}.");

        return to_route('products.show', $product)->with('status', "{$product->name} archived. It no longer shows in new orders.");
    }

    public function restore(Request $request, Product $product): RedirectResponse
    {
        abort_unless($request->user()->can('products.delete'), 403);
        $product->abortUnlessInCurrentCompany()->update(['active' => true]);
        $this->logger->log(ActivityEvent::ProductRestored, "Restored product {$product->name}.");

        return to_route('products.show', $product)->with('status', "{$product->name} restored.");
    }

    /**
     * "incl. GST", "excl. GST" or null when the company isn't registered for GST.
     */
    private function priceNote(): ?string
    {
        $company = $this->context->current();

        return $company->gst_registered ? ($company->prices_include_gst ? 'incl. GST' : 'excl. GST') : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(?Product $product, bool $duplicate = false): array
    {
        $company = $this->context->current();
        $taxCodes = $company->taxCodes()->where(fn ($q) => $q->where('active', true)->orWhere('id', $product?->tax_code_id))
            ->orderByDesc('rate')->get();
        $editing = $product !== null && ! $duplicate;

        return [
            'product' => $editing ? $product : null,
            'source' => $product,
            'state' => $this->formState($product, $duplicate, $company->track_expiry_default),
            'categories' => ProductCategory::options(),
            'brands' => Brand::options(),
            'suppliers' => auth()->user()->can('suppliers.view') ? Supplier::options($company->id, $product?->supplier_id) : null,
            'canAddSupplier' => auth()->user()->can('suppliers.create'),
            // Examples that fit what this shop sells.
            'optionExample' => match ($company->code) {
                'FURN' => ['Colour', 'Oak, Walnut, Black'],
                'FOOD' => ['Flavour', 'Original, Spicy, Garlic'],
                default => ['Size', '250 ml, 500 ml, 1 L'],
            },
            'taxCodes' => $taxCodes->mapWithKeys(fn ($t) => [$t->id => "{$t->name} ({$t->rateLabel()})"])->all(),
            'defaultTaxCode' => $product?->tax_code_id ?? ($taxCodes->firstWhere('code', $company->gst_registered ? 'GST' : 'FRE') ?? $taxCodes->first())?->id,
            'contentUnits' => ProductVariant::CONTENT_UNITS,
            // Furniture is bought by its measurements; elsewhere they stay folded until filled in.
            'sizeMatters' => $company->code === 'FURN',
            'priceNote' => $this->priceNote(),
            'canSeeCosts' => auth()->user()->can('products.costs'),
            'maxPhotos' => SaveProductRequest::MAX_PHOTOS,
        ];
    }

    /**
     * Starting state for the Alpine product form.
     *
     * @return array<string, mixed>
     */
    private function formState(?Product $product, bool $duplicate, bool $trackExpiryDefault): array
    {
        if ($product === null) {
            return [
                'type' => 'stock',
                'supplierId' => '',
                'hasVariants' => false,
                'trackExpiry' => $trackExpiryDefault,
                'units' => [['key' => 'u1', 'id' => null, 'name' => 'Pcs', 'factor' => 1]],
                'attributes' => [],
                'variants' => [$this->blankVariant()],
            ];
        }

        $units = $product->units->map(fn ($u) => ['key' => 'u'.$u->id, 'id' => $duplicate ? null : $u->id, 'name' => $u->name, 'factor' => $u->factor])->values();
        $attributes = [];

        foreach ($product->has_variants ? $product->variants : [] as $variant) {
            foreach ($variant->options ?? [] as $name => $value) {
                $attributes[$name] ??= [];
                in_array($value, $attributes[$name], true) || $attributes[$name][] = $value;
            }
        }

        return [
            'type' => $product->type,
            'supplierId' => (string) $product->supplier_id,
            'hasVariants' => $product->has_variants,
            'trackExpiry' => $product->track_expiry,
            'units' => $units->all(),
            'attributes' => collect($attributes)->map(fn ($values, $name) => ['name' => $name, 'values' => $values])->values()->all(),
            'variants' => $product->variants->map(fn (ProductVariant $v) => [
                'key' => 'v'.$v->id,
                'id' => $duplicate ? null : $v->id,
                'sku' => $duplicate ? '' : $v->sku,
                'options' => (object) ($v->options ?? []),
                'photo' => $duplicate ? '' : (string) $v->photo_id,
                'price' => $this->plain($v->price),
                'initial_cost' => $this->plain($v->initial_cost),
                'content_quantity' => $this->plain($v->content_quantity),
                'content_unit' => $v->content_unit ?? '',
                'weight_kg' => $this->plain($v->weight_kg),
                'length_cm' => $this->plain($v->length_cm),
                'width_cm' => $this->plain($v->width_cm),
                'height_cm' => $this->plain($v->height_cm),
                'barcodes' => (object) ($duplicate ? [] : $v->barcodes->filter(fn ($b) => ! $b->internal)->mapWithKeys(fn ($b) => ['u'.$b->unit_id => $b->code])->all()),
                'internal' => $duplicate ? null : $v->barcodes->firstWhere('internal', true)?->code,
            ])->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function blankVariant(): array
    {
        return [
            'key' => 'v'.Str::lower(Str::random(6)), 'id' => null, 'sku' => '', 'options' => (object) [], 'photo' => '', 'price' => '', 'initial_cost' => '',
            'content_quantity' => '', 'content_unit' => '', 'weight_kg' => '', 'length_cm' => '', 'width_cm' => '', 'height_cm' => '',
            'barcodes' => (object) [], 'internal' => null,
        ];
    }

    /**
     * "12.50" → "12.5", "10.0000" → "10", null → "".
     */
    private function plain(mixed $value): string
    {
        $value = (string) $value;

        return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
