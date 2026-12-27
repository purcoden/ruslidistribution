<?php

namespace Database\Seeders;

use App\Modules\Catalog\Models\Brand;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductCategory;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Catalog\Support\ProductSaver;
use App\Modules\Organization\Models\Company;
use App\Modules\Sales\Models\PriceBreak;
use App\Support\CompanyContext;
use Database\Seeders\Concerns\SeedsShopCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * The ANA Foods range from the web store design, for the store's company (STORE_COMPANY, default FOOD):
 * products with pack and carton units, carton prices from 1, 5 and 15 cartons, shop details, and a photo gallery (the
 * pack first, then ingredient and serving photos from database/seeders/food).
 *
 * Safe to run again: a product whose SKU already exists isn't added twice and keeps its prices and texts, but it is
 * switched on in the web store again and its photos are replaced. It adds no stock, no barcodes
 * (each item gets an internal one until the real EAN is entered) and no costs. Tax codes use the
 * company's GST code; check them with your accountant.
 *
 *   php artisan db:seed --class=AnaFoodsCatalogSeeder
 */
class AnaFoodsCatalogSeeder extends Seeder
{
    use SeedsShopCatalog {
        upload as private galleryUpload;
    }

    protected function photoDir(): string
    {
        return 'food';
    }

    /** Pack photos live with the storefront's own pictures, gallery photos in database/seeders/food. */
    protected function upload(string $photo): ?UploadedFile
    {
        return $this->galleryUpload(str_contains($photo, '/') ? $photo : "../../../resources/storefront/assets/images/{$photo}");
    }

    public function run(ProductSaver $saver, CompanyContext $context): void
    {
        $company = Company::query()->where('code', config('store.company'))->first();
        if (! $company) {
            $this->command?->warn('No company with code '.config('store.company').'. Run the main seeders first.');

            return;
        }
        $context->set($company);
        setPermissionsTeamId($company->id);

        $brand = Brand::query()->where('company_id', $company->id)->where('name', 'ANA Foods')->first()
            ?? Brand::query()->forceCreate(['company_id' => $company->id, 'name' => 'ANA Foods']);
        $taxCode = $company->taxCodes()->where('code', $company->gst_registered ? 'GST' : 'FRE')->value('id') ?? $company->taxCodes()->value('id');
        $added = $refreshed = 0;

        foreach ($this->products() as $row) {
            $uploads = array_values(array_filter(array_map($this->upload(...), [$row['photo'], ...array_map(fn (string $name) => "gallery/{$name}", $row['gallery'])])));
            $existing = ProductVariant::query()->where('company_id', $company->id)->where('sku', $row['sku'])->first()?->product;
            if ($existing) {
                $existing->forceFill(['active' => true, 'web_visible' => true])->save();
                $refreshed += $this->replacePhotos($existing, $uploads) ? 1 : 0;

                continue;
            }
            $category = ProductCategory::query()->where('company_id', $company->id)->whereNull('parent_id')->where('name', $row['category'])->first()
                ?? ProductCategory::query()->forceCreate(['company_id' => $company->id, 'name' => $row['category']]);

            DB::transaction(function () use ($saver, $company, $row, $brand, $category, $taxCode, $uploads) {
                $product = $saver->save($company, null, [
                    'name' => $row['name'], 'description' => $row['description'], 'type' => 'stock',
                    'category_id' => $category->id, 'brand_id' => $brand->id, 'tax_code_id' => $taxCode,
                    'track_expiry' => true, 'has_variants' => false,
                    'web_visible' => true, 'featured' => $row['featured'],
                    'origin' => $row['origin'], 'ingredients' => $row['ingredients'], 'allergens' => $row['allergens'],
                    'units' => [
                        ['key' => 'u1', 'id' => null, 'name' => $row['pack'], 'factor' => 1],
                        ['key' => 'u2', 'id' => null, 'name' => 'Carton', 'factor' => $row['per_carton']],
                    ],
                    'attributes' => [],
                    'variants' => [[
                        'id' => null, 'sku' => $row['sku'], 'options' => [], 'price' => $row['pack_price'],
                        'content_quantity' => $row['content'][0], 'content_unit' => $row['content'][1], 'barcodes' => [],
                    ]],
                ], $uploads, false);

                $variant = $product->variants()->firstOrFail();
                $carton = $product->units()->where('factor', $row['per_carton'])->firstOrFail();
                foreach ($row['carton_prices'] as $min => $price) {
                    PriceBreak::query()->forceCreate(['company_id' => $company->id, 'variant_id' => $variant->id, 'unit_id' => $carton->id, 'min_quantity' => $min, 'price' => $price]);
                }
            });
            $added++;
        }

        // A starting catalogue isn't news for customers.
        Product::query()->where('company_id', $company->id)->whereNull('announced_at')->toBase()->update(['announced_at' => now()]);
        $this->command?->info("ANA Foods catalogue: {$added} products added, {$refreshed} switched on with new photos, for {$company->name}. Stock: php artisan stock:opening --company={$company->code} --cartons=20");
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function products(): array
    {
        return [
            [
                'sku' => 'ANF-GTS-120L', 'name' => 'Long Fish Crackers (Getes) — 120g', 'category' => 'Fish Crackers (Getes)',
                'description' => 'Authentic Bangka-style elongated mackerel fish crackers (getes) crafted with tapioca flour, real mackerel paste, and aromatic garlic. Light, savoury crunch ready for retail display.',
                'origin' => 'Bangka, Indonesia', 'ingredients' => 'Tapioca Flour (55%), Mackerel Paste (25%), Garlic (3%), Salt, Sugar, Seasoning Powder, Vegetable Oil.', 'allergens' => 'CONTAINS: FISH', 'featured' => true,
                'content' => [120, 'g'], 'pack' => 'Pack', 'per_carton' => 20,
                'pack_price' => 0.95, 'carton_prices' => [1 => 16.8, 5 => 15.8, 15 => 14.9],
                'photo' => 'long_fish_crackers', 'gallery' => ['serve-noodles-crackers', 'serve-nasi-goreng-plate'],
            ],
            [
                'sku' => 'ANF-GTS-250L', 'name' => 'Long Fish Crackers (Getes) — 250g', 'category' => 'Fish Crackers (Getes)',
                'description' => 'Family-size 250g pouch of Bangka Long Fish Crackers made with 25% mackerel paste and crisp tapioca flour. Sealed clear pouches designed for Asian grocers and pantry aisles.',
                'origin' => 'Bangka, Indonesia', 'ingredients' => 'Tapioca Flour (55%), Mackerel Paste (25%), Garlic (3%), Salt, Sugar, Seasoning Powder, Vegetable Oil.', 'allergens' => 'CONTAINS: FISH', 'featured' => false,
                'content' => [250, 'g'], 'pack' => 'Pack', 'per_carton' => 12,
                'pack_price' => 1.95, 'carton_prices' => [1 => 21.6, 5 => 20.4, 15 => 19.4],
                'photo' => 'long_fish_crackers', 'gallery' => ['serve-rawon-crackers', 'serve-nasi-goreng-crackers'],
            ],
            [
                'sku' => 'ANF-GTS-250B', 'name' => 'Fish Ball Crackers (Getes) — 250g', 'category' => 'Fish Crackers (Getes)',
                'description' => 'Golden puffed Bangka Fish Ball Crackers (getes bulat) delivering rich umami mackerel flavour in a shareable 250g pack. Popular across grocers and restaurants.',
                'origin' => 'Bangka, Indonesia', 'ingredients' => 'Tapioca Flour (55%), Mackerel Paste (FISH) (25%), Garlic (3%), Salt, Sugar, Seasoning Powder, Vegetable Oil.', 'allergens' => 'CONTAINS: FISH', 'featured' => false,
                'content' => [250, 'g'], 'pack' => 'Pack', 'per_carton' => 6,
                'pack_price' => 2.45, 'carton_prices' => [1 => 13.8, 5 => 13, 15 => 12.2],
                'photo' => 'fish_ball_crackers', 'gallery' => ['serve-nasi-goreng-crackers', 'serve-noodles-crackers'],
            ],
            [
                'sku' => 'ANF-GTS-120B', 'name' => 'Fish Ball Crackers (Getes) — 120g', 'category' => 'Fish Crackers (Getes)',
                'description' => 'Handy 120g grab-and-go pouch of crisp Bangka Fish Ball Crackers with authentic garlic-mackerel seasoning and generous shelf life.',
                'origin' => 'Bangka, Indonesia', 'ingredients' => 'Tapioca Flour (55%), Mackerel Paste (FISH) (25%), Garlic (3%), Salt, Sugar, Seasoning Powder, Vegetable Oil.', 'allergens' => 'CONTAINS: FISH', 'featured' => false,
                'content' => [120, 'g'], 'pack' => 'Pack', 'per_carton' => 20,
                'pack_price' => 1.05, 'carton_prices' => [1 => 19.2, 5 => 18.2, 15 => 17.4],
                'photo' => 'fish_ball_crackers', 'gallery' => ['serve-nasi-goreng-plate', 'serve-rawon-crackers'],
            ],
            [
                'sku' => 'ANF-PEP-600W', 'name' => 'Bangka White Peppercorns — 600g', 'category' => 'Spices & Peppercorns',
                'description' => '100% pure whole Muntok-region white peppercorns harvested in Bangka, Indonesia. Fragrant, clean heat prized by home cooks, commercial kitchens, and specialty stores.',
                'origin' => 'Bangka, Indonesia', 'ingredients' => '100% White Peppercorns.', 'allergens' => null, 'featured' => true,
                'content' => [600, 'g'], 'pack' => 'Pouch', 'per_carton' => 10,
                'pack_price' => 4.1, 'carton_prices' => [1 => 38, 5 => 36.2, 15 => 34.5],
                'photo' => 'white_peppercorns', 'gallery' => ['spice-peppercorns'],
            ],
            [
                'sku' => 'ANF-PEP-075G', 'name' => 'Ground White Pepper Shaker — 75g', 'category' => 'Spices & Peppercorns',
                'description' => 'Finely milled 100% Bangka white pepper packed in clear 75g tabletop shaker jars for effortless seasoning in home kitchens and cafes.',
                'origin' => 'Bangka, Indonesia', 'ingredients' => '100% Ground White Pepper.', 'allergens' => null, 'featured' => false,
                'content' => [75, 'g'], 'pack' => 'Jar', 'per_carton' => 24,
                'pack_price' => 0.75, 'carton_prices' => [1 => 16.5, 5 => 15.6, 15 => 14.7],
                'photo' => 'ground_pepper', 'gallery' => ['spice-ground-pepper'],
            ],
            [
                'sku' => 'ANF-SHL-200F', 'name' => 'Crispy Fried Shallots (Bawang Goreng) — 200g', 'category' => 'Crispy Shallots & Pantry',
                'description' => 'Golden, ultra-crispy Indonesian fried red shallots sliced evenly and lightly cooked in clean vegetable oil. Ready-to-sprinkle pantry essential with zero flour fillers.',
                'origin' => 'Indonesia', 'ingredients' => 'Shallot, Vegetable Oil.', 'allergens' => null, 'featured' => true,
                'content' => [200, 'g'], 'pack' => 'Pouch', 'per_carton' => 12,
                'pack_price' => 2.05, 'carton_prices' => [1 => 22.8, 5 => 21.6, 15 => 20.5],
                'photo' => 'fried_shallots', 'gallery' => ['raw-shallots', 'serve-shallots'],
            ],
            [
                'sku' => 'ANF-EBI-200P', 'name' => 'Dried Shrimp Potato Chips (Keripik Kentang Ebi) — 200g', 'category' => 'Potato Chips & Snacks',
                'description' => 'Crispy, savoury thinly cut potato chips seasoned with authentic dried shrimp powder (ebi), garlic, and gentle coastal spice.',
                'origin' => 'Indonesia', 'ingredients' => 'Potato (91.7%), Vegetable Oil (4.6%), Shrimp Powder (CRUSTACEAN) (1.8%), Salt, Sugar, Seasoning Powder.', 'allergens' => 'CONTAINS: CRUSTACEAN', 'featured' => true,
                'content' => [200, 'g'], 'pack' => 'Pouch', 'per_carton' => 12,
                'pack_price' => 1.9, 'carton_prices' => [1 => 21, 5 => 19.9, 15 => 18.8],
                'photo' => 'shrimp_chips', 'gallery' => ['bowl-chips', 'pile-chips'],
            ],
        ];
    }
}
