<?php

namespace Database\Seeders;

use App\Modules\Catalog\Models\Brand;
use App\Modules\Catalog\Models\ProductCategory;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Catalog\Support\ProductSaver;
use App\Modules\Organization\Models\Company;
use App\Support\CompanyContext;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;

/**
 * Demo range for the ANA Furniture online shop (FURNITURE_COMPANY, default FURN), matching the shop design:
 * sofa, armchairs, dining chair, coffee table and bed frame, with colours or sizes, dimensions and photos.
 *
 * Safe to run again: products whose first SKU already exists are left alone. It adds no stock and no costs;
 * add opening stock with `php artisan stock:opening --company=FURN --cartons=10`. Prices and dimensions are
 * examples: change them in the admin panel before selling.
 *
 *   php artisan db:seed --class=AnaFurnitureCatalogSeeder
 */
class AnaFurnitureCatalogSeeder extends Seeder
{
    public function run(ProductSaver $saver, CompanyContext $context): void
    {
        $code = config('store.furniture.company');
        $company = Company::query()->where('code', $code)->first();
        if (! $company) {
            $this->command?->warn("No company with code {$code}. Run the main seeders first.");

            return;
        }
        $context->set($company);
        setPermissionsTeamId($company->id);

        $brand = Brand::query()->where('company_id', $company->id)->where('name', 'ANA Furniture')->first()
            ?? Brand::query()->forceCreate(['company_id' => $company->id, 'name' => 'ANA Furniture']);
        $taxCode = $company->taxCodes()->where('code', $company->gst_registered ? 'GST' : 'FRE')->value('id') ?? $company->taxCodes()->value('id');
        $added = 0;

        foreach ($this->products() as $row) {
            $skus = array_column($row['variants'], 'sku');
            if (ProductVariant::query()->where('company_id', $company->id)->whereIn('sku', $skus)->exists()) {
                continue;
            }
            $category = ProductCategory::query()->where('company_id', $company->id)->whereNull('parent_id')->where('name', $row['category'])->first()
                ?? ProductCategory::query()->forceCreate(['company_id' => $company->id, 'name' => $row['category']]);

            $uploads = [];
            foreach ($row['photos'] as $file) {
                $path = resource_path('furniture/assets/images/'.$file);
                if (is_file($path)) {
                    // Copy first: the saver moves uploads into storage.
                    $copy = tempnam(sys_get_temp_dir(), 'anaf');
                    copy($path, $copy);
                    $uploads[] = new UploadedFile($copy, $file, 'image/jpeg', null, true);
                }
            }

            [$width, $height, $depth] = $row['size'];
            $saver->save($company, null, [
                'name' => $row['name'], 'description' => $row['description'], 'type' => 'stock',
                'category_id' => $category->id, 'brand_id' => $brand->id, 'tax_code_id' => $taxCode,
                'track_expiry' => false, 'has_variants' => count($row['variants']) > 1,
                'web_visible' => true, 'featured' => $row['featured'],
                'units' => [['key' => 'u1', 'id' => null, 'name' => 'Each', 'factor' => 1]],
                'attributes' => [],
                'variants' => array_map(fn (array $v) => [
                    'id' => null, 'sku' => $v['sku'], 'options' => $v['options'], 'price' => $v['price'],
                    'width_cm' => $v['size'][0] ?? $width, 'height_cm' => $v['size'][1] ?? $height, 'length_cm' => $v['size'][2] ?? $depth,
                    'weight_kg' => $row['weight'], 'barcodes' => [],
                ], $row['variants']),
            ], $uploads, false);
            $added++;
        }

        $this->command?->info("ANA Furniture catalogue: {$added} products added for {$company->name}.");
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function products(): array
    {
        return [
            [
                'name' => 'Modern Sofa', 'category' => 'Sofa', 'featured' => true, 'size' => [210, 85, 90], 'weight' => 48,
                'description' => "A deep three-seater with soft foam cushions and solid timber legs.\nThe fabric is easy to clean and the back cushions are fixed, so it keeps its shape.",
                'photos' => ['modern-sofa.jpg'],
                'variants' => [
                    ['sku' => 'ANAF-SOF-GRN', 'options' => ['Colour' => 'Green'], 'price' => 499],
                    ['sku' => 'ANAF-SOF-BEI', 'options' => ['Colour' => 'Beige'], 'price' => 499],
                    ['sku' => 'ANAF-SOF-GRY', 'options' => ['Colour' => 'Grey'], 'price' => 499],
                ],
            ],
            [
                'name' => 'Modern Armchair', 'category' => 'Chair', 'featured' => true, 'size' => [78, 80, 75], 'weight' => 17,
                'description' => 'A perfect blend of comfort and style. High quality fabric with solid wood legs that fits any modern interior.',
                'photos' => ['modern-armchair.jpg', 'modern-armchair-2.jpg'],
                'variants' => [
                    ['sku' => 'ANAF-ARM-GRN', 'options' => ['Colour' => 'Green'], 'price' => 299],
                    ['sku' => 'ANAF-ARM-BEI', 'options' => ['Colour' => 'Beige'], 'price' => 299],
                    ['sku' => 'ANAF-ARM-GRY', 'options' => ['Colour' => 'Grey'], 'price' => 299],
                    ['sku' => 'ANAF-ARM-BRN', 'options' => ['Colour' => 'Brown'], 'price' => 299],
                ],
            ],
            [
                'name' => 'Dining Chair', 'category' => 'Chair', 'featured' => true, 'size' => [45, 82, 50], 'weight' => 5,
                'description' => 'A solid timber dining chair with a curved back rail and a wide, comfortable seat.',
                'photos' => ['dining-chair.jpg'],
                'variants' => [['sku' => 'ANAF-DCH-WAL', 'options' => ['Colour' => 'Walnut'], 'price' => 129]],
            ],
            [
                'name' => 'Wooden Coffee Table', 'category' => 'Table', 'featured' => true, 'size' => [110, 45, 60], 'weight' => 18,
                'description' => 'A timber coffee table with soft rounded edges and a lower shelf for books and baskets.',
                'photos' => ['coffee-table.jpg'],
                'variants' => [['sku' => 'ANAF-CTB-BRN', 'options' => ['Colour' => 'Brown'], 'price' => 199]],
            ],
            [
                'name' => 'Cloud Lounge Chair', 'category' => 'Chair', 'featured' => false, 'size' => [80, 82, 78], 'weight' => 16,
                'description' => 'A rounded lounge chair in soft bouclé-look fabric on tapered timber legs.',
                'photos' => ['lounge-chair.jpg'],
                'variants' => [['sku' => 'ANAF-LCH-CRM', 'options' => ['Colour' => 'Cream'], 'price' => 349]],
            ],
            [
                'name' => 'Linen Bed Frame', 'category' => 'Bed', 'featured' => false, 'size' => [160, 110, 210], 'weight' => 55,
                'description' => 'An upholstered bed frame with a panelled headboard and a slatted base. Mattress not included.',
                'photos' => ['bed-frame.jpg'],
                'variants' => [
                    ['sku' => 'ANAF-BED-QN', 'options' => ['Size' => 'Queen'], 'price' => 899, 'size' => [160, 110, 210]],
                    ['sku' => 'ANAF-BED-KG', 'options' => ['Size' => 'King'], 'price' => 1099, 'size' => [190, 110, 210]],
                ],
            ],
        ];
    }
}
