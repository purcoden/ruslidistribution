<?php

namespace App\Modules\Catalog\Http\Requests;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductBarcode;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Purchasing\Models\Supplier;
use App\Support\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * One request for the whole product: details, units, variants with prices and barcodes, photos.
 * Units are matched by a "key" chosen in the form, because new units have no id yet.
 */
class SaveProductRequest extends FormRequest
{
    public const MAX_PHOTOS = 16;

    public function product(): ?Product
    {
        return $this->route('product');
    }

    public function authorize(): bool
    {
        return $this->user()->can($this->product() ? 'products.update' : 'products.create');
    }

    protected function prepareForValidation(): void
    {
        $variants = collect($this->input('variants', []))->map(function ($variant) {
            if (! is_array($variant)) {
                return $variant;
            }

            $sku = trim((string) ($variant['sku'] ?? ''));
            $variant['sku'] = $sku === '' ? null : $sku;
            $variant['barcodes'] = collect($variant['barcodes'] ?? [])->map(fn ($code) => trim((string) $code) ?: null)->all();

            return $variant;
        })->all();

        $this->merge(['variants' => $variants, 'supplier_name' => trim((string) $this->input('supplier_name')) ?: null]);
    }

    public function rules(): array
    {
        $companyId = app(CompanyContext::class)->id();
        $currentTax = $this->product()?->tax_code_id;
        $decimal = fn (int $places, int|float $max) => ['nullable', 'numeric', "decimal:0,{$places}", 'min:0', "max:{$max}"];

        return [
            'name' => ['required', 'string', 'max:190'],
            'description' => ['nullable', 'string', 'max:5000'],
            'type' => ['required', Rule::in(array_keys(Product::TYPES))],
            'category_id' => ['nullable', 'integer', Rule::exists('product_categories', 'id')->where('company_id', $companyId)],
            'brand_id' => ['nullable', 'integer', Rule::exists('brands', 'id')->where('company_id', $companyId)],
            ...$this->supplierRules($companyId),
            'tax_code_id' => ['required', 'integer', Rule::exists('tax_codes', 'id')->where('company_id', $companyId)
                ->where(fn ($q) => $q->where('active', true)->orWhere('id', $currentTax))],
            'track_expiry' => ['boolean'],
            'web_visible' => ['boolean'],
            'refundable' => ['boolean'],
            'featured' => ['boolean'],
            'origin' => ['nullable', 'string', 'max:80'],
            'allergens' => ['nullable', 'string', 'max:160'],
            'ingredients' => ['nullable', 'string', 'max:2000'],
            'has_variants' => ['boolean'],

            'units' => ['required', 'array', 'min:1', 'max:6'],
            'units.*.key' => ['required', 'string', 'max:20', 'distinct'],
            'units.*.id' => ['nullable', 'integer'],
            'units.*.name' => ['required', 'string', 'max:30', 'distinct:ignore_case'],
            'units.*.factor' => ['required', 'integer', 'min:1', 'max:100000'],

            'attributes' => ['array', 'max:3'],
            'attributes.*.name' => ['required', 'string', 'max:30', 'distinct:ignore_case'],
            'attributes.*.values' => ['required', 'array', 'min:1', 'max:30'],
            'attributes.*.values.*' => ['required', 'string', 'max:40'],

            'variants' => ['required', 'array', 'min:1', 'max:100'],
            'variants.*.id' => ['nullable', 'integer'],
            'variants.*.sku' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9._\/-]+$/', 'distinct:ignore_case'],
            'variants.*.options' => ['nullable', 'array'],
            'variants.*.options.*' => ['string', 'max:40'],
            'variants.*.price' => ['required', ...array_slice($decimal(2, 9_999_999), 1)],
            'variants.*.initial_cost' => $decimal(4, 9_999_999),
            'variants.*.content_quantity' => ['nullable', 'numeric', 'decimal:0,3', 'gt:0', 'max:999999', 'required_with:variants.*.content_unit'],
            'variants.*.content_unit' => ['nullable', Rule::in(array_keys(ProductVariant::CONTENT_UNITS)), 'required_with:variants.*.content_quantity'],
            'variants.*.weight_kg' => $decimal(3, 99_999),
            'variants.*.length_cm' => $decimal(1, 99_999),
            'variants.*.width_cm' => $decimal(1, 99_999),
            'variants.*.height_cm' => $decimal(1, 99_999),
            'variants.*.barcodes' => ['nullable', 'array'],
            'variants.*.barcodes.*' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9-]+$/'],

            // A saved photo's id, or "new:0" for the first upload.
            'variants.*.photo' => ['nullable', 'string', 'regex:/^(new:)?\d{1,18}$/'],

            'photos' => ['nullable', 'array', 'max:'.self::MAX_PHOTOS],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'remove_photos' => ['nullable', 'array'],
            'remove_photos.*' => ['integer'],
            'main_photo' => ['nullable', 'integer'],
        ];
    }

    /**
     * New stock items need a supplier: one from the list or a new name. Products from before suppliers were kept can still be
     * saved without one. People who can't see suppliers aren't asked, and what is set stays.
     *
     * @return array<string, list<mixed>>
     */
    private function supplierRules(int $companyId): array
    {
        if (! $this->user()->can('suppliers.view')) {
            return ['supplier_id' => ['exclude'], 'supplier_name' => ['exclude']];
        }
        $current = $this->product()?->supplier_id;
        $canAdd = $this->user()->can('suppliers.create');
        $needed = $this->input('type') === 'stock' && ! $this->filled('supplier_name') && ($this->product() === null || $current !== null)
            && ($canAdd || Supplier::options($companyId, $current) !== []);

        return [
            'supplier_id' => [$needed ? 'required' : 'nullable', 'integer', Rule::exists('suppliers', 'id')->where('company_id', $companyId)
                ->where(fn ($q) => $q->where('active', true)->orWhere('id', $current))],
            'supplier_name' => $canAdd ? ['nullable', 'string', 'max:190', function (string $attribute, string $value, \Closure $fail) use ($companyId) {
                if (Supplier::named($companyId, $value)?->active === false) {
                    $fail("{$value} is an inactive supplier. Make it active under Suppliers first.");
                }
            }] : ['exclude'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Please enter the product name.',
            'supplier_id.required' => 'Choose the supplier, or add a new one.',
            'supplier_id.exists' => 'Choose an active supplier.',
            'tax_code_id.required' => 'Choose a tax code.',
            'tax_code_id.exists' => 'Choose an active tax code.',
            'units.*.name.required' => 'Unit :position needs a name, for example Pcs or Carton.',
            'units.*.name.distinct' => 'Unit names must be different.',
            'units.*.factor.min' => 'Unit :position must contain at least 1.',
            'attributes.*.name.required' => 'Option :position needs a name, for example Colour.',
            'attributes.*.name.distinct' => 'Option names must be different.',
            'attributes.*.values.required' => 'Option :position needs at least one value.',
            'variants.*.sku.regex' => 'SKU :position: use letters, numbers, dots, dashes or slashes.',
            'variants.*.sku.distinct' => 'SKU :position is used twice in this product.',
            'variants.*.price.required' => 'Enter a price for SKU :position (0 is allowed).',
            'variants.*.price.decimal' => 'Price :position: use up to 2 decimal places.',
            'variants.*.initial_cost.decimal' => 'Purchase price :position: use up to 4 decimal places.',
            'variants.*.content_quantity.required_with' => 'Content :position needs a quantity and a unit.',
            'variants.*.content_unit.required_with' => 'Content :position needs a quantity and a unit.',
            'variants.*.barcodes.*.regex' => 'Barcodes use letters, numbers and dashes only.',
            'photos.max' => 'Up to '.self::MAX_PHOTOS.' photos per product.',
            'photos.*.image' => 'Photos must be images (JPG, PNG or WebP).',
            'photos.*.max' => 'Each photo can be up to 8 MB.',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $this->checkUnits($validator);
            $this->checkVariants($validator);
            $this->checkCodesAreFree($validator);
            $this->checkPhotoCount($validator);
        }];
    }

    private function checkUnits(Validator $validator): void
    {
        $units = collect($this->input('units'));

        if ((int) $units->first()['factor'] !== 1) {
            $validator->errors()->add('units', 'The first unit is the base unit and must contain 1.');
        }

        if ($units->skip(1)->contains(fn ($u) => (int) $u['factor'] === 1)) {
            $validator->errors()->add('units', 'Only the base unit contains 1. Other units contain more, for example Carton = 24.');
        }

        $ownIds = $this->product()?->units()->pluck('id')->all() ?? [];

        if ($units->pluck('id')->filter()->diff($ownIds)->isNotEmpty()) {
            $validator->errors()->add('units', 'A unit no longer exists. Reload the page and try again.');
        }
    }

    private function checkVariants(Validator $validator): void
    {
        $variants = collect($this->input('variants'));
        $ownIds = $this->product()?->variants()->pluck('id')->all() ?? [];

        if ($variants->pluck('id')->filter()->diff($ownIds)->isNotEmpty()) {
            $validator->errors()->add('variants', 'A SKU no longer exists. Reload the page and try again.');
        }

        $unitKeys = collect($this->input('units'))->pluck('key')->all();

        if ($variants->contains(fn ($v) => array_diff(array_keys($v['barcodes'] ?? []), $unitKeys) !== [])) {
            $validator->errors()->add('variants', 'A barcode belongs to a unit that was removed. Reload the page and try again.');
        }

        if (! $this->boolean('has_variants')) {
            if ($variants->count() !== 1) {
                $validator->errors()->add('variants', 'A product without variants has exactly one SKU.');
            }

            return;
        }

        $attributes = collect($this->input('attributes', []));

        if ($attributes->isEmpty()) {
            $validator->errors()->add('attributes', 'Add at least one option, for example Colour, or turn variants off.');

            return;
        }

        $names = $attributes->pluck('name')->all();
        $combos = [];

        foreach ($variants as $i => $variant) {
            $options = $variant['options'] ?? [];
            $position = $i + 1;

            if (array_keys($options) != $names) {
                $validator->errors()->add("variants.{$i}.options", "SKU {$position} must have a value for every option.");

                continue;
            }

            foreach ($attributes as $attribute) {
                if (! in_array($options[$attribute['name']], $attribute['values'], true)) {
                    $validator->errors()->add("variants.{$i}.options", "SKU {$position}: “{$options[$attribute['name']]}” isn't one of the {$attribute['name']} values.");
                }
            }

            $combo = mb_strtolower(implode('|', $options));

            if (isset($combos[$combo])) {
                $validator->errors()->add("variants.{$i}.options", 'Two SKUs have the same options: '.implode(' · ', $options).'.');
            }

            $combos[$combo] = true;
        }
    }

    private function checkCodesAreFree(Validator $validator): void
    {
        $companyId = app(CompanyContext::class)->id();
        $ownVariantIds = $this->product()?->variants()->pluck('id')->all() ?? [];
        $variants = collect($this->input('variants'));

        $skus = $variants->pluck('sku')->filter();
        $taken = ProductVariant::query()->where('company_id', $companyId)->whereIn('sku', $skus)->whereNotIn('id', $ownVariantIds)->pluck('sku');

        foreach ($taken as $sku) {
            $validator->errors()->add('variants', "SKU {$sku} is already used by another product.");
        }

        /** @var Collection<int, string> $codes */
        $codes = $variants->flatMap(fn ($v) => array_values(array_filter($v['barcodes'] ?? [])));

        foreach ($codes->duplicates()->unique() as $code) {
            $validator->errors()->add('variants', "Barcode {$code} is entered twice.");
        }

        $used = ProductBarcode::query()->where('company_id', $companyId)->whereIn('code', $codes->unique())
            ->whereNotIn('variant_id', $ownVariantIds)->with('variant.product:id,name')->get();

        foreach ($used as $barcode) {
            $validator->errors()->add('variants', "Barcode {$barcode->code} already belongs to {$barcode->variant->product->name} ({$barcode->variant->sku}).");
        }
    }

    private function checkPhotoCount(Validator $validator): void
    {
        $kept = $this->product()?->photos()->whereNotIn('id', $this->input('remove_photos', []))->count() ?? 0;

        if ($kept + count($this->file('photos', [])) > self::MAX_PHOTOS) {
            $validator->errors()->add('photos', 'Up to '.self::MAX_PHOTOS.' photos per product. Remove some first.');
        }
    }
}
