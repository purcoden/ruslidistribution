<?php

namespace App\Modules\Catalog\Support;

use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Catalog\Models\Brand;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductCategory;
use App\Modules\Catalog\Models\ProductPhoto;
use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Labels\Models\LabelReprint;
use App\Modules\Organization\Models\Company;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Settings\Models\TaxCode;
use App\Support\ChangeSummary;
use App\Support\Enums\ActivityEvent;
use App\Support\Money;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Saves a product with its units, SKUs, barcodes and photos in one transaction, and logs what changed,
 * including every price, cost and tax code change.
 */
final class ProductSaver
{
    public function __construct(private readonly ActivityLogger $logger) {}

    /**
     * @param  array<string, mixed>  $data  validated SaveProductRequest data
     * @param  list<UploadedFile>  $uploads
     * @param  bool  $log  false when the caller logs one entry for many products (imports)
     */
    public function save(Company $company, ?Product $product, array $data, array $uploads, bool $canSeeCosts, bool $log = true): Product
    {
        $paths = [];

        try {
            return DB::transaction(function () use ($company, $product, $data, $uploads, $canSeeCosts, $log, &$paths) {
                $creating = $product === null;
                $product ??= new Product;
                $product->company_id = $company->getKey();
                $isService = $data['type'] === 'service';

                $product->fill([
                    'name' => trim($data['name']),
                    'description' => filled($data['description'] ?? null) ? trim($data['description']) : null,
                    'category_id' => $data['category_id'] ?? null,
                    'brand_id' => $data['brand_id'] ?? null,
                    'tax_code_id' => $data['tax_code_id'],
                    'type' => $data['type'],
                    'has_variants' => (bool) ($data['has_variants'] ?? false),
                    'track_expiry' => ! $isService && (bool) ($data['track_expiry'] ?? false),
                    'web_visible' => ! $isService && (bool) ($data['web_visible'] ?? true),
                    // The import doesn't have it: leave what is set.
                    'refundable' => (bool) ($data['refundable'] ?? ($creating || $product->refundable)),
                    'featured' => ! $isService && (bool) ($data['featured'] ?? false),
                    'origin' => filled($data['origin'] ?? null) ? trim($data['origin']) : null,
                    'allergens' => filled($data['allergens'] ?? null) ? trim($data['allergens']) : null,
                    'ingredients' => filled($data['ingredients'] ?? null) ? trim($data['ingredients']) : null,
                ]);

                if (filled($data['supplier_name'] ?? null)) {
                    $supplier = Supplier::namedOrNew($company->getKey(), $data['supplier_name']);
                    $product->supplier_id = $supplier->id;
                    if ($log && $supplier->wasRecentlyCreated) {
                        $this->logger->log(ActivityEvent::SupplierCreated, "Added supplier {$supplier->name} ({$supplier->code}) with product {$product->name}.");
                    }
                } elseif (array_key_exists('supplier_id', $data)) {
                    $product->supplier_id = $data['supplier_id'];
                }

                $changes = $creating ? [] : ChangeSummary::of($product, [
                    'name' => 'name', 'description' => 'description', 'category_id' => 'category', 'brand_id' => 'brand', 'supplier_id' => 'supplier',
                    'tax_code_id' => 'tax code', 'type' => 'type', 'has_variants' => 'has variants', 'track_expiry' => 'tracks expiry',
                    'web_visible' => 'in the online shop', 'refundable' => 'change-of-mind returns', 'featured' => 'best seller', 'origin' => 'origin', 'allergens' => 'allergens', 'ingredients' => 'ingredients',
                ], [
                    'description' => fn ($v) => filled($v) ? Str::limit((string) $v, 40) : '—',
                    'category_id' => fn ($id) => $id ? (ProductCategory::query()->find($id)?->name ?? '—') : '—',
                    'brand_id' => fn ($id) => $id ? (Brand::query()->find($id)?->name ?? '—') : '—',
                    'supplier_id' => fn ($id) => $id ? (Supplier::query()->find($id)?->name ?? '—') : '—',
                    'tax_code_id' => fn ($id) => TaxCode::query()->find($id)?->code ?? '—',
                    'type' => fn ($v) => $v === 'service' ? 'service' : 'stock item',
                    'has_variants' => ChangeSummary::yesNo(...),
                    'track_expiry' => ChangeSummary::yesNo(...),
                    'web_visible' => ChangeSummary::yesNo(...),
                    'refundable' => ChangeSummary::yesNo(...),
                    'featured' => ChangeSummary::yesNo(...),
                    'ingredients' => fn ($v) => filled($v) ? Str::limit((string) $v, 40) : '—',
                ]);
                $product->save();

                $units = $this->syncUnits($product, $data['units'], $changes);
                $variants = $this->syncVariants($company, $product, $data, $units, $isService, $canSeeCosts, $changes);
                $added = $this->syncPhotos($product, $data, $uploads, $changes, $paths);
                $this->syncVariantPhotos($product, $data, $variants, $added, $changes);

                $product->load('variants');
                $skus = $product->variants->pluck('sku')->implode(', ');

                if (! $log) {
                    // Logged by the caller.
                } elseif ($creating) {
                    $this->logger->log(ActivityEvent::ProductCreated, "Added product {$product->name} ({$skus}).");
                } elseif ($changes !== []) {
                    $this->logger->log(ActivityEvent::ProductUpdated, "Updated product {$product->name}: ".implode('; ', $changes).'.');
                } else {
                    $this->logger->log(ActivityEvent::ProductUpdated, "Saved product {$product->name} with no changes.");
                }

                return $product;
            });
        } catch (\Throwable $e) {
            // Files stored before the transaction failed would otherwise be orphaned.
            foreach ($paths as $path) {
                Storage::disk('public')->delete($path);
            }

            throw $e;
        }
    }

    /**
     * @param  list<array{key: string, id?: int|null, name: string, factor: int|string}>  $rows
     * @param  list<string>  $changes
     * @return array<string, ProductUnit> form key => unit
     */
    private function syncUnits(Product $product, array $rows, array &$changes): array
    {
        $existing = $product->units()->get()->keyBy('id');
        $byKey = [];

        foreach (array_values($rows) as $sort => $row) {
            $unit = isset($row['id']) && $existing->has($row['id']) ? $existing->pull($row['id']) : new ProductUnit;
            $before = $unit->exists ? "{$unit->name} × {$unit->factor}" : null;
            $unit->fill(['name' => trim($row['name']), 'factor' => (int) $row['factor'], 'sort' => $sort]);
            $unit->product()->associate($product);
            $after = "{$unit->name} × {$unit->factor}";
            $unit->save();

            if ($product->wasRecentlyCreated) {
                // New product: units are part of the "added" entry.
            } elseif ($before === null) {
                $changes[] = "added unit {$after}";
            } elseif ($before !== $after) {
                $changes[] = "unit ‘{$before}’ → ‘{$after}’";
            }

            $byKey[$row['key']] = $unit;
        }

        foreach ($existing as $removed) {
            $changes[] = "removed unit {$removed->name}";
            $removed->delete();
        }

        return $byKey;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, ProductUnit>  $units
     * @param  list<string>  $changes
     * @return list<ProductVariant> in the order of the submitted rows
     */
    private function syncVariants(Company $company, Product $product, array $data, array $units, bool $isService, bool $canSeeCosts, array &$changes): array
    {
        $existing = $product->variants()->with('barcodes')->get()->keyBy('id');
        $hasVariants = (bool) ($data['has_variants'] ?? false);
        $baseUnit = collect($units)->first(fn (ProductUnit $u) => $u->factor === 1);
        $pendingSkus = [];
        $variants = [];

        foreach (array_values($data['variants']) as $sort => $row) {
            $variant = isset($row['id']) && $existing->has($row['id']) ? $existing->pull($row['id']) : new ProductVariant;
            $isNew = ! $variant->exists;
            $variant->company_id = $company->getKey();
            $variant->product()->associate($product);

            $attributes = [
                'options' => $hasVariants ? $row['options'] : null,
                'price' => $row['price'],
                'content_quantity' => $row['content_quantity'] ?? null,
                'content_unit' => $row['content_unit'] ?? null,
                'weight_kg' => $row['weight_kg'] ?? null,
                'length_cm' => $row['length_cm'] ?? null,
                'width_cm' => $row['width_cm'] ?? null,
                'height_cm' => $row['height_cm'] ?? null,
                'sort' => $sort,
            ];

            if ($canSeeCosts) {
                $attributes['initial_cost'] = $row['initial_cost'] ?? null;
            }

            if (filled($row['sku'] ?? null)) {
                $attributes['sku'] = $row['sku'];
            } elseif ($isNew) {
                $attributes['sku'] = 'TMP-'.Str::random(12);
                $pendingSkus[] = $variant;
            }

            $variant->fill($attributes);
            $label = $variant->sku;

            if (! $isNew) {
                foreach (ChangeSummary::of($variant, ['sku' => 'SKU', 'price' => 'price', 'initial_cost' => 'purchase price'], [
                    'price' => fn ($v) => Money::format($v),
                    'initial_cost' => fn ($v) => Money::cost($v),
                ]) as $line) {
                    $changes[] = "{$label}: {$line}";
                }
            }

            $priceChanged = ! $isNew && ! $isService && $variant->isDirty('price');
            $oldPrice = (string) $variant->getOriginal('price');
            $variant->save();

            if ($priceChanged) {
                LabelReprint::record($variant, $oldPrice, (string) $variant->price);
            }

            if ($isNew && ! $product->wasRecentlyCreated && ! in_array($variant, $pendingSkus, true)) {
                $changes[] = "added SKU {$variant->sku} at ".Money::format($variant->price);
            }

            $this->syncBarcodes($company, $variant, $row['barcodes'] ?? [], $units, $baseUnit, $isService, $changes, ! $product->wasRecentlyCreated);
            $variants[] = $variant;
        }

        foreach ($pendingSkus as $i => $variant) {
            // Automatic SKU: company code + product number, plus a suffix for each variant.
            $base = $company->code.'-'.str_pad((string) $product->getKey(), 5, '0', STR_PAD_LEFT);
            $variant->sku = $hasVariants ? $this->freeSku($company, "{$base}-".($variant->sort + 1)) : $this->freeSku($company, $base);
            $variant->save();

            if (! $product->wasRecentlyCreated) {
                $changes[] = "added SKU {$variant->sku} at ".Money::format($variant->price);
            }
        }

        foreach ($existing as $removed) {
            $changes[] = "removed SKU {$removed->sku}";
            $removed->delete();
        }

        return $variants;
    }

    private function freeSku(Company $company, string $sku): string
    {
        $candidate = $sku;

        for ($n = 2; ProductVariant::query()->where('company_id', $company->getKey())->where('sku', $candidate)->exists(); $n++) {
            $candidate = "{$sku}-{$n}";
        }

        return $candidate;
    }

    /**
     * @param  array<string, string|null>  $codes  unit key => code
     * @param  array<string, ProductUnit>  $units
     * @param  list<string>  $changes
     */
    private function syncBarcodes(Company $company, ProductVariant $variant, array $codes, array $units, ?ProductUnit $baseUnit, bool $isService, array &$changes, bool $logChanges): void
    {
        $current = $variant->barcodes()->get()->keyBy('unit_id');

        foreach ($units as $key => $unit) {
            $code = $codes[$key] ?? null;
            $barcode = $current->pull($unit->getKey());

            // Goods without a manufacturer barcode get an internal one on the base unit, kept from then on.
            if ($code === null && $unit->is($baseUnit) && ! $isService) {
                $code = $barcode?->internal ? $barcode->code : InternalBarcode::generate($company->getKey());
                $internal = true;
            } else {
                $internal = $barcode !== null && $barcode->internal && $barcode->code === $code;
            }

            if ($code === null) {
                if ($barcode) {
                    $logChanges && $changes[] = "{$variant->sku}: removed {$unit->name} barcode {$barcode->code}";
                    $barcode->delete();
                }

                continue;
            }

            if ($barcode?->code === $code) {
                continue;
            }

            if ($logChanges) {
                $changes[] = "{$variant->sku}: {$unit->name} barcode ‘".($barcode->code ?? '—')."’ → ‘{$code}’";
            }

            $barcode?->delete();
            $variant->barcodes()->create(['company_id' => $company->getKey(), 'unit_id' => $unit->getKey(), 'code' => $code, 'internal' => $internal]);
        }

        // Barcodes of units that no longer exist were removed with the unit.
        $current->each->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<UploadedFile>  $uploads
     * @param  list<string>  $changes
     * @param  list<string>  $paths  stored files, for clean-up if the transaction fails
     * @return list<ProductPhoto> the new photos, in the order of the uploads
     */
    private function syncPhotos(Product $product, array $data, array $uploads, array &$changes, array &$paths): array
    {
        $remove = array_map('intval', $data['remove_photos'] ?? []);

        foreach ($product->photos()->whereIn('id', $remove)->get() as $photo) {
            $photo->delete();
            $changes[] = 'removed a photo';
        }

        $sort = (int) $product->photos()->max('sort');
        $added = [];

        foreach ($uploads as $file) {
            $path = $file->store("products/{$product->company_id}", 'public');
            $paths[] = $path;
            $added[] = $product->photos()->create(['path' => $path, 'sort' => ++$sort]);
        }

        if ($uploads !== [] && ! $product->wasRecentlyCreated) {
            $changes[] = 'added '.count($uploads).' '.Str::plural('photo', count($uploads));
        }

        if (($main = $data['main_photo'] ?? null) && $product->photos()->whereKey($main)->exists()) {
            $ordered = $product->photos()->get()->sortBy(fn ($p) => $p->getKey() === (int) $main ? -1 : $p->sort)->values();
            $ordered->each(fn ($photo, $i) => $photo->update(['sort' => $i]));
        }

        return $added;
    }

    /**
     * Each row names one of the product's photos: "12" is a saved photo, "new:0" the first upload. Rows without the
     * field (imports) keep what they have.
     *
     * @param  array<string, mixed>  $data
     * @param  list<ProductVariant>  $variants
     * @param  list<ProductPhoto>  $added
     * @param  list<string>  $changes
     */
    private function syncVariantPhotos(Product $product, array $data, array $variants, array $added, array &$changes): void
    {
        $photos = $product->photos()->pluck('id')->all();

        foreach (array_values($data['variants']) as $i => $row) {
            if (! array_key_exists('photo', $row)) {
                continue;
            }
            $photo = (string) $row['photo'];
            $id = match (true) {
                ! $product->has_variants || $photo === '' => null,
                str_starts_with($photo, 'new:') => ($added[(int) substr($photo, 4)] ?? null)?->getKey(),
                default => in_array((int) $photo, $photos, true) ? (int) $photo : null,
            };
            // Removing a photo has already taken it off its variants, but not off the models here.
            $variant = $variants[$i]->refresh();
            if ($variant->photo_id === $id) {
                continue;
            }
            $variant->photo()->associate($id)->save();
            if (! $product->wasRecentlyCreated) {
                $changes[] = "{$variant->sku}: ".($id ? 'photo changed' : 'photo taken off');
            }
        }
    }
}
