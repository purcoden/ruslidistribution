<?php

namespace Database\Seeders;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Organization\Models\Company;
use App\Modules\Store\Models\StoreTestimonial;
use App\Modules\Store\Support\Shop;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;

/**
 * Testimonials for the retail shops (ANA Furniture, ANA Shop), published straight away.
 *
 * Reads real customer reviews from database/seeders/data/testimonials.json (copy testimonials.example.json; the real
 * file is not committed, so customer names stay out of git). Only add reviews in a customer's own words, with their
 * permission. Running again updates matching reviews (same shop, name and text) instead of adding them twice, and removes
 * the preview reviews below.
 *
 * Without that file, in the local environment only, each shop gets four published reviews named "Demo review" that say
 * they are a preview, so the home page layout can be checked. They are never added in production.
 *
 *   php artisan db:seed --class=StoreTestimonialSeeder
 */
class StoreTestimonialSeeder extends Seeder
{
    public const DEMO_NAME = 'Demo review';

    private const DEMO = [
        ['Preview only: real customer reviews appear here once you publish them in Settings → Web content.', 5],
        ['Ask customers who are happy with their order if you may quote them, then add their own words.', 5],
        ['Link a review to the product the customer bought, so shoppers can open it from here.', 4],
        ['Shoppers can write a review on any product page. It stays hidden until your team publishes it.', 5],
    ];

    public function run(): void
    {
        $path = database_path('seeders/data/testimonials.json');
        if (is_file($path)) {
            $this->import($path);

            return;
        }

        if (! app()->environment('local')) {
            $this->command?->warn('No database/seeders/data/testimonials.json: nothing added. Copy testimonials.example.json and add real customer reviews.');

            return;
        }

        foreach (array_keys(Shop::RETAIL) as $shop) {
            $company = $this->company($shop);
            if (! $company) {
                continue;
            }
            // Reviews are about products, so each preview is linked to one the shop features.
            $products = Product::query()->where('company_id', $company->id)->where('active', true)->where('web_visible', true)
                ->orderByDesc('featured')->orderBy('id')->limit(count(self::DEMO))->pluck('id');
            foreach (self::DEMO as $sort => [$quote, $rating]) {
                $this->save($company, ['name' => self::DEMO_NAME, 'location' => 'Not a real customer', 'quote' => $quote, 'rating' => $rating, 'product_id' => $products[$sort] ?? null], 100 + $sort);
            }
        }
        $this->command?->info('Local preview: four published "Demo review" testimonials per shop. Add real reviews in database/seeders/data/testimonials.json and run again to replace them.');
    }

    private function import(string $path): void
    {
        $data = json_decode((string) file_get_contents($path), true);
        if (! is_array($data)) {
            $this->command?->error('database/seeders/data/testimonials.json is not valid JSON.');

            return;
        }

        foreach (array_keys(Shop::RETAIL) as $shop) {
            $rows = $data[$shop] ?? [];
            $company = $this->company($shop);
            if (! $company || ! is_array($rows) || ! $rows) {
                continue;
            }

            $saved = 0;
            foreach (array_values($rows) as $i => $row) {
                $check = Validator::make(is_array($row) ? $row : [], [
                    'name' => ['required', 'string', 'max:80'],
                    'location' => ['nullable', 'string', 'max:80'],
                    'quote' => ['required', 'string', 'min:10', 'max:600'],
                    'rating' => ['nullable', 'integer', 'between:1,5'],
                    'product' => ['nullable', 'string', 'max:64'],
                    'published' => ['nullable', 'boolean'],
                ]);
                if ($check->fails()) {
                    $this->command?->warn("{$shop} #".($i + 1).' skipped: '.implode(' ', $check->errors()->all()));

                    continue;
                }
                if ($row['name'] === self::DEMO_NAME) {
                    continue;
                }
                $this->save($company, $check->validated(), $i);
                $saved++;
            }

            $removed = StoreTestimonial::query()->where('company_id', $company->id)->where('name', self::DEMO_NAME)->delete();
            $this->command?->info("{$company->name}: {$saved} testimonials saved".($removed ? ", {$removed} preview reviews removed" : '').'.');
        }
    }

    /** @param  array<string, mixed>  $row */
    private function save(Company $company, array $row, int $sort): void
    {
        $productId = filled($row['product'] ?? null)
            ? ProductVariant::query()->where('company_id', $company->id)->where('sku', $row['product'])->value('product_id')
            : ($row['product_id'] ?? null);
        if (filled($row['product'] ?? null) && ! $productId) {
            $this->command?->warn("{$company->name}: no product with SKU {$row['product']}, review saved without a product.");
        }

        $testimonial = StoreTestimonial::query()->where('company_id', $company->id)->where('name', $row['name'])->where('quote', $row['quote'])->first()
            ?? tap(new StoreTestimonial, fn (StoreTestimonial $t) => $t->company_id = $company->id);
        $testimonial->fill([
            'name' => $row['name'], 'location' => $row['location'] ?? null, 'quote' => $row['quote'], 'rating' => $row['rating'] ?? null,
            'product_id' => $productId, 'published' => $row['published'] ?? true, 'sort' => $sort,
        ])->save();
    }

    private function company(string $shop): ?Company
    {
        return Company::query()->where('code', Shop::companyCode($shop))->first();
    }
}
