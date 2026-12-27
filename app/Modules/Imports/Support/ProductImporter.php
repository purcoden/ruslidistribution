<?php

namespace App\Modules\Imports\Support;

use App\Models\User;
use App\Modules\Catalog\Models\Brand;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductBarcode;
use App\Modules\Catalog\Models\ProductCategory;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Catalog\Support\ProductSaver;
use App\Modules\Organization\Models\Company;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Settings\Models\TaxCode;

/**
 * One row per SKU. Rows with the same product name become one product with variants (each needs its own
 * options, e.g. "Colour: Grey; Size: L"). Categories, brands and suppliers that don't exist yet are created.
 */
final class ProductImporter extends Importer
{
    private const UNIT_SLOTS = [2, 3];

    public function __construct(private readonly ProductSaver $saver) {}

    public function type(): string
    {
        return 'products';
    }

    public function label(): string
    {
        return 'Products';
    }

    public function permission(): string
    {
        return 'products.create';
    }

    public function indexRoute(): string
    {
        return 'products.index';
    }

    public function columns(): array
    {
        return [
            'name' => ['Product name', true, 'Rows with the same name become one product with variants.', 'Jasmine rice 5 kg'],
            'sku' => ['SKU', false, 'Blank = automatic. Letters, numbers, dots, dashes or slashes.', 'RICE-JSM-5'],
            'options' => ['Variant options', false, 'Only for products with variants, e.g. “Colour: Grey; Size: L”. Needed on every row of that product.', ''],
            'description' => ['Description', false, '', ''],
            'category' => ['Category', false, 'Created when missing. A subcategory as “Parent > Child”.', 'Pantry > Rice'],
            'brand' => ['Brand', false, 'Created when missing.', 'Golden Grain'],
            'supplier' => ['Supplier', false, 'Who you buy it from. Created when missing.', 'Sunrise Wholesale'],
            'tax_code' => ['Tax code', false, 'Code from Settings → Tax codes, e.g. GST or FRE. Blank = GST.', 'FRE'],
            'type' => ['Type', false, '“stock” or “service”. Blank = stock.', 'stock'],
            'track_expiry' => ['Track expiry', false, 'yes or no. Blank = the company setting.', 'yes'],
            'price' => ['Price', true, 'Selling price per base unit, entered the way Settings → GST says (including or excluding GST).', '12.00'],
            'purchase_price' => ['Purchase price', false, 'Starting cost per base unit, excluding GST. Needs permission to see costs.', '8.50'],
            'net_content' => ['Net content', false, 'For unit prices on shelf labels: “500 g”, “1.5 L”, “5 kg”, “6 each”.', '5 kg'],
            'weight_kg' => ['Weight (kg)', false, 'Shipping weight.', '5.1'],
            'base_unit' => ['Base unit', false, 'Stock is counted in this. Blank = Pcs.', 'Bag'],
            'barcode' => ['Barcode', false, 'Base unit barcode. Blank = an internal barcode is made. Format the column as Text in Excel so leading zeros stay.', '9300000000019'],
            'unit_2' => ['Unit 2', false, 'A pack, e.g. Carton.', 'Carton'],
            'unit_2_qty' => ['Unit 2 contains', false, 'How many base units are in it.', '4'],
            'unit_2_barcode' => ['Unit 2 barcode', false, '', ''],
            'unit_3' => ['Unit 3', false, '', ''],
            'unit_3_qty' => ['Unit 3 contains', false, '', ''],
            'unit_3_barcode' => ['Unit 3 barcode', false, '', ''],
        ];
    }

    public function check(array $rows, Company $company, User $user): ImportCheck
    {
        $check = new ImportCheck;
        $canSeeCosts = $user->can('products.costs');
        $canAddSuppliers = $user->can('suppliers.create');
        $suppliers = [];
        $taxCodes = TaxCode::query()->where('company_id', $company->id)->where('active', true)->get()->keyBy(fn ($t) => strtoupper($t->code));
        $defaultTax = $taxCodes->get('GST') ?? $taxCodes->first();
        $products = Product::query()->where('company_id', $company->id)->pluck('name')->map(fn ($n) => mb_strtolower($n))->flip();
        $skus = ProductVariant::query()->where('company_id', $company->id)->pluck('sku')->map(fn ($s) => mb_strtolower($s))->flip();
        $barcodes = ProductBarcode::query()->where('company_id', $company->id)->pluck('code')->flip();
        $seenSkus = [];
        $seenBarcodes = [];
        $groups = [];

        foreach ($rows as ['row' => $row, 'values' => $v]) {
            $fail = fn (string $m) => $check->fail($row, $m);
            $v['type'] = mb_strtolower(trim($v['type']));

            foreach ($this->validateRow($v, [
                'name' => ['required', 'string', 'max:190'],
                'sku' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9._\/-]+$/'],
                'description' => ['nullable', 'string', 'max:5000'],
                'brand' => ['nullable', 'string', 'max:80'],
                'supplier' => ['nullable', 'string', 'max:190'],
                'type' => ['nullable', 'in:stock,service'],
                'price' => ['bail', 'required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999'],
                'purchase_price' => ['bail', 'nullable', 'numeric', 'decimal:0,4', 'min:0', 'max:9999999'],
                'weight_kg' => ['bail', 'nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:99999'],
                'base_unit' => ['nullable', 'string', 'max:30'],
            ], ['type.in' => 'Type must be “stock” or “service”.', 'price.decimal' => 'Price: use up to 2 decimal places.']) as $message) {
                $fail($message);
            }

            $isService = $v['type'] === 'service';
            $tax = $v['tax_code'] === '' ? $defaultTax : $taxCodes->get(strtoupper($v['tax_code']));
            if (! $tax) {
                $fail("Tax code “{$v['tax_code']}” isn’t an active tax code of {$company->name}.");
            }
            if (! self::isYesNo($v['track_expiry'])) {
                $fail('Track expiry must be yes or no.');
            }
            if ($v['purchase_price'] !== '' && ! $canSeeCosts) {
                $fail('Leave Purchase price empty: you don’t have permission to see costs.');
            }

            $supplier = trim($v['supplier']);
            if ($supplier !== '') {
                $known = $suppliers[mb_strtolower($supplier)] ??= Supplier::named($company->id, $supplier) ?? false;
                if ($known === false && ! $canAddSuppliers) {
                    $fail("Supplier “{$supplier}” doesn’t exist and you don’t have permission to add suppliers.");
                } elseif ($known && ! $known->active) {
                    $fail("Supplier “{$supplier}” is inactive.");
                }
            }

            $options = $this->options($v['options'], $fail);
            $category = $this->categoryPath($v['category'], $fail);
            [$contentQty, $contentUnit] = $this->content($v['net_content'], $fail);

            // Units and their barcodes, keyed u1 (base), u2, u3 as in the product form.
            $units = [['key' => 'u1', 'name' => trim($v['base_unit']) ?: 'Pcs', 'factor' => 1]];
            $codes = ['u1' => $v['barcode']];
            foreach (self::UNIT_SLOTS as $n) {
                $unitName = trim($v["unit_{$n}"]);
                if ($unitName === '' && $v["unit_{$n}_qty"] === '' && $v["unit_{$n}_barcode"] === '') {
                    continue;
                }
                $qty = $v["unit_{$n}_qty"];
                if ($unitName === '' || mb_strlen($unitName) > 30 || ! ctype_digit($qty) || (int) $qty < 2 || (int) $qty > 100000) {
                    $fail("Unit {$n} needs a name and a whole number of base units (2 or more).");

                    continue;
                }
                $units[] = ['key' => "u{$n}", 'name' => $unitName, 'factor' => (int) $qty];
                $codes["u{$n}"] = $v["unit_{$n}_barcode"];
            }
            if (count(array_unique(array_map(fn ($u) => mb_strtolower($u['name']), $units))) !== count($units)) {
                $fail('Unit names must be different.');
            }
            if (count(array_unique(array_column($units, 'factor'))) !== count($units)) {
                $fail('Two units can’t contain the same number of base units.');
            }

            foreach (array_filter($codes, 'filled') as $code) {
                if ($isService) {
                    $fail('Services have no barcodes.');
                } elseif (strlen($code) > 64 || ! preg_match('/^[A-Za-z0-9-]+$/', $code)) {
                    $fail("Barcode {$code}: use letters, numbers and dashes only.");
                } elseif (isset($barcodes[$code])) {
                    $fail("Barcode {$code} already belongs to another item.");
                } elseif (isset($seenBarcodes[$code])) {
                    $fail("Barcode {$code} is in the file twice (row {$seenBarcodes[$code]}).");
                }
                $seenBarcodes[$code] ??= $row;
            }

            $sku = trim($v['sku']);
            if ($sku !== '') {
                $key = mb_strtolower($sku);
                if (isset($skus[$key])) {
                    $fail("SKU {$sku} already exists.");
                } elseif (isset($seenSkus[$key])) {
                    $fail("SKU {$sku} is in the file twice (row {$seenSkus[$key]}).");
                }
                $seenSkus[$key] ??= $row;
            }

            $name = trim($v['name']);
            $groupKey = mb_strtolower($name);
            if ($name !== '' && isset($products[$groupKey]) && ! isset($groups[$groupKey])) {
                $fail("A product called “{$name}” already exists.");
            }

            $variant = [
                'sku' => $sku === '' ? null : $sku,
                'options' => $options,
                'price' => $v['price'],
                'initial_cost' => $v['purchase_price'] === '' ? null : $v['purchase_price'],
                'content_quantity' => $contentQty,
                'content_unit' => $contentUnit,
                'weight_kg' => $v['weight_kg'] === '' ? null : $v['weight_kg'],
                'barcodes' => array_map(fn ($c) => $c === '' ? null : $c, $codes),
            ];

            if (! isset($groups[$groupKey])) {
                $groups[$groupKey] = [
                    'rows' => [$row],
                    'category' => $category,
                    'brand' => trim($v['brand']) ?: null,
                    'data' => [
                        'name' => $name,
                        'supplier_name' => $supplier ?: null,
                        'description' => $v['description'] ?: null,
                        'tax_code_id' => $tax?->id,
                        'type' => $isService ? 'service' : 'stock',
                        'track_expiry' => ! $isService && self::yes($v['track_expiry'], (bool) $company->track_expiry_default),
                        'units' => $units,
                        'variants' => [$variant],
                    ],
                ];

                continue;
            }

            $group = &$groups[$groupKey];
            $first = $group['rows'][0];
            $group['rows'][] = $row;
            if (array_map(fn ($u) => [mb_strtolower($u['name']), $u['factor']], $units) !== array_map(fn ($u) => [mb_strtolower($u['name']), $u['factor']], $group['data']['units'])) {
                $fail("Units must match the first row of “{$name}” (row {$first}).");
            }
            if (count($group['rows']) > 100) {
                $fail('A product can have up to 100 variants.');
            }
            $group['data']['variants'][] = $variant;
            unset($group);
        }

        foreach ($groups as $group) {
            $variants = $group['data']['variants'];
            $hasVariants = count($variants) > 1 || $variants[0]['options'] !== [];

            if ($hasVariants) {
                foreach ($variants as $i => $variant) {
                    if ($variant['options'] === []) {
                        $check->fail($group['rows'][$i], "“{$group['data']['name']}” has several rows, so each needs Variant options.");
                    }
                }
                $combos = array_map(fn ($variant) => mb_strtolower(json_encode($variant['options'])), $variants);
                foreach (array_diff_assoc($combos, array_unique($combos)) as $i => $combo) {
                    $check->fail($group['rows'][$i], "Variant options repeat an earlier row of “{$group['data']['name']}”.");
                }
            }

            $group['data']['has_variants'] = $hasVariants;
            $check->items[] = $group;
            $check->preview[] = [
                'row' => $group['rows'][0],
                'title' => $group['data']['name'],
                'subtitle' => implode(' · ', array_filter([
                    $hasVariants ? count($variants).' variants' : ($variants[0]['sku'] ?? 'Automatic SKU'),
                    implode(' / ', array_map(fn ($u) => $u['factor'] > 1 ? "{$u['name']} × {$u['factor']}" : $u['name'], $group['data']['units'])),
                    $group['category'] ? implode(' > ', $group['category']) : null,
                ])),
                'note' => null,
            ];
        }

        return $check;
    }

    public function import(ImportCheck $check, Company $company, User $user): int
    {
        $canSeeCosts = $user->can('products.costs');
        $categories = [];
        $brands = [];

        foreach ($check->items as $group) {
            $data = $group['data'];

            if ($group['category']) {
                $parentId = null;
                foreach ($group['category'] as $name) {
                    $key = ($parentId ?? 0).'/'.mb_strtolower($name);
                    $categories[$key] ??= ProductCategory::query()->where('company_id', $company->id)->where('parent_id', $parentId)->where('name', $name)->first()?->id
                        ?? ProductCategory::query()->forceCreate(['company_id' => $company->id, 'parent_id' => $parentId, 'name' => $name])->id;
                    $parentId = $categories[$key];
                }
                $data['category_id'] = $parentId;
            }

            if ($group['brand']) {
                $key = mb_strtolower($group['brand']);
                $brands[$key] ??= Brand::query()->where('company_id', $company->id)->where('name', $group['brand'])->first()?->id
                    ?? Brand::query()->forceCreate(['company_id' => $company->id, 'name' => $group['brand']])->id;
                $data['brand_id'] = $brands[$key];
            }

            $this->saver->save($company, null, $data, [], $canSeeCosts, log: false);
        }

        return count($check->items);
    }

    /**
     * "Colour: Grey; Size: L" (or "=" instead of ":").
     *
     * @return array<string, string>
     */
    private function options(string $value, \Closure $fail): array
    {
        $options = [];
        foreach (array_filter(array_map('trim', preg_split('/[;\n]/', $value) ?: [])) as $pair) {
            $parts = preg_split('/\s*[:=]\s*/', $pair, 2);
            if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '' || mb_strlen($parts[0]) > 30 || mb_strlen($parts[1]) > 40) {
                $fail('Variant options: write them as “Colour: Grey; Size: L”.');

                return [];
            }
            $options[ucfirst($parts[0])] = $parts[1];
        }
        if (count($options) > 3) {
            $fail('Up to 3 variant options per product.');
        }

        return $options;
    }

    /**
     * @return list<string>|null
     */
    private function categoryPath(string $value, \Closure $fail): ?array
    {
        if (trim($value) === '') {
            return null;
        }
        $path = array_values(array_filter(array_map('trim', explode('>', $value))));
        if (count($path) > 2 || collect($path)->contains(fn ($p) => mb_strlen($p) > 80)) {
            $fail('Category: up to two levels, “Parent > Child”.');

            return null;
        }

        return $path;
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    private function content(string $value, \Closure $fail): array
    {
        if (trim($value) === '') {
            return [null, null];
        }
        if (! preg_match('/^(\d+(?:[.,]\d{1,3})?)\s*(g|kg|ml|l|each|ea)$/i', trim($value), $m) || (float) str_replace(',', '.', $m[1]) <= 0) {
            $fail('Net content: write it as “500 g”, “1.5 L”, “5 kg” or “6 each”.');

            return [null, null];
        }
        $unit = mb_strtolower($m[2]);

        return [str_replace(',', '.', $m[1]), $unit === 'each' ? 'ea' : $unit];
    }
}
