<?php

namespace Database\Seeders;

use App\Modules\Catalog\Models\Brand;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductCategory;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Catalog\Support\ProductSaver;
use App\Modules\Organization\Models\Company;
use App\Modules\Store\Models\StoreArticle;
use App\Support\CompanyContext;
use Database\Seeders\Concerns\SeedsShopCatalog;
use Illuminate\Database\Seeder;

/**
 * Demo range for the ANA Shop online shop (ANA_SHOP_COMPANY, default SHOP): about 100 everyday packaged goods (kelontong)
 * in eight categories, with net content for unit pricing, origin and allergens, and real photos, up to three each
 * (database/seeders/grocery, from Unsplash and Pexels; see the README there). A dozen go on sale for 30 days. Basic
 * foods use the GST-free tax code; snacks, soft drinks, toiletries and household items carry GST.
 *
 * Safe to run again: a product whose SKU already exists is not added twice, but its photos are replaced. The fresh food
 * this demo used to sell is hidden from the shop, not deleted, so its stock and orders stay. It adds no stock: add
 * opening stock with `php artisan stock:opening --company=SHOP --cartons=20`. Prices, origins and ingredients are
 * examples: check them against your own stock and labels before selling.
 *
 *   php artisan db:seed --class=AnaShopCatalogSeeder
 */
class AnaShopCatalogSeeder extends Seeder
{
    use SeedsShopCatalog;

    /** Demo products on sale, % off. */
    private const SALES = [
        'Jasmine Rice' => 15, 'Instant Fried Noodles' => 20, 'Extra Virgin Olive Oil' => 25, 'Coconut Milk' => 15,
        'Sea Salt Potato Chips' => 20, 'Roasted Mixed Nuts' => 25, 'Coffee Beans' => 20, 'Tea Bags' => 15,
        'Handmade Lavender Soap' => 30, 'Laundry Powder' => 20, 'Microfibre Cloths' => 25, 'Toilet Paper' => 10,
    ];

    /** Categories whose items carry GST; the rest are GST-free basic food. */
    private const TAXABLE = ['Snacks & Biscuits', 'Drinks', 'Personal Care', 'Laundry & Cleaning', 'Household'];

    /** Categories without a best-before date. */
    private const NON_FOOD = ['Personal Care', 'Laundry & Cleaning', 'Household'];

    /** Categories of the earlier fresh food demo. Products still in one of them move to their new category. */
    private const OLD_CATEGORIES = ['Fruit', 'Vegetables', 'Dairy & Eggs', 'Bakery', 'Meat & Seafood', 'Pantry', 'Snacks & Drinks', 'Frozen', 'Household'];

    /** SKUs of the earlier fresh food demo that ANA Shop no longer sells. */
    private const RETIRED = [
        'ANAS-APL-PL1', 'ANAS-APL-RG1', 'ANAS-BAN-CAV', 'ANAS-ORA-NAV', 'ANAS-ORA-V1', 'ANAS-ORA-V3', 'ANAS-MAN-IMP', 'ANAS-STR-250',
        'ANAS-BLU-125', 'ANAS-WAT-HLF', 'ANAS-AVO-1', 'ANAS-AVO-4', 'ANAS-MAN-KP', 'ANAS-LEM-500', 'ANAS-PIN-EA', 'ANAS-PEA-PAC',
        'ANAS-POT-2', 'ANAS-POT-4', 'ANAS-TOM-TRU', 'ANAS-CAR-1K', 'ANAS-BRO-EA', 'ANAS-SPI-120', 'ANAS-ONI-1K', 'ANAS-CUC-500',
        'ANAS-CAP-MIX', 'ANAS-LET-COS', 'ANAS-KAL-BUN', 'ANAS-MLK-1L', 'ANAS-MLK-2L', 'ANAS-MLK-3L', 'ANAS-GOU-200', 'ANAS-BLC-150',
        'ANAS-BUT-250', 'ANAS-YOG-500', 'ANAS-YOG-1K', 'ANAS-YOC-4', 'ANAS-SDS-800', 'ANAS-RYE-700', 'ANAS-SDW-800', 'ANAS-CHK-WHL',
        'ANAS-CHB-500', 'ANAS-CHB-1K', 'ANAS-SCF-2', 'ANAS-SAL-2', 'ANAS-BBQ-PK', 'ANAS-OJ-1L', 'ANAS-OJ-2L', 'ANAS-ICM-1L',
        'ANAS-ICC-4', 'ANAS-FMB-1K', 'ANAS-PIZ-VEG',
    ];

    /** Guides of the earlier demo that were about fresh food. */
    private const RETIRED_ARTICLES = ['How to Store Fruit and Vegetables So They Last', 'Five Quick Breakfasts for Busy Mornings', 'Getting the Most from Fresh Bread'];

    protected function photoDir(): string
    {
        return 'grocery';
    }

    public function run(ProductSaver $saver, CompanyContext $context): void
    {
        $code = config('store.grocery.company');
        $company = Company::query()->where('code', $code)->first();
        if (! $company) {
            $this->command?->warn("No company with code {$code}. Run the main seeders first.");

            return;
        }
        $context->set($company);
        setPermissionsTeamId($company->id);

        $brand = Brand::query()->where('company_id', $company->id)->where('name', 'ANA Shop')->first()
            ?? Brand::query()->forceCreate(['company_id' => $company->id, 'name' => 'ANA Shop']);
        $codes = $company->taxCodes()->pluck('id', 'code');
        $gst = $company->gst_registered ? ($codes['GST'] ?? $codes->first()) : ($codes['FRE'] ?? $codes->first());
        $free = $codes['FRE'] ?? $gst;
        $added = 0;
        $refreshed = 0;

        foreach ($this->products() as $row) {
            $skus = array_column($row['variants'], 0);
            $existing = ProductVariant::query()->where('company_id', $company->id)->whereIn('sku', $skus)->first()?->product;
            if ($existing) {
                $this->moveCategory($existing, $row['category']);
                $refreshed += $this->refreshPhotos($existing, $row['photo']) ? 1 : 0;
                $this->demoSale($existing, self::SALES);

                continue;
            }

            $category = $this->category($company->id, $row['category']);
            $taxable = $row['gst'] ?? in_array($row['category'], self::TAXABLE, true);

            $saver->save($company, null, [
                'name' => $row['name'], 'description' => $row['description'], 'type' => 'stock',
                'category_id' => $category->id, 'brand_id' => $brand->id, 'tax_code_id' => $taxable ? $gst : $free,
                'track_expiry' => ! in_array($row['category'], self::NON_FOOD, true), 'has_variants' => count($row['variants']) > 1,
                'web_visible' => true, 'featured' => $row['featured'] ?? false,
                'origin' => $row['origin'] ?? null, 'ingredients' => $row['ingredients'] ?? null, 'allergens' => $row['allergens'] ?? null,
                'units' => [['key' => 'u1', 'id' => null, 'name' => 'Each', 'factor' => 1]],
                'attributes' => [],
                'variants' => array_map(fn (array $v) => [
                    'id' => null, 'sku' => $v[0], 'options' => $v[1], 'price' => $v[2],
                    'content_quantity' => $v[3] ?? null, 'content_unit' => $v[4] ?? null, 'barcodes' => [],
                ], $row['variants']),
            ], $this->photos($row['photo']), false);
            $added++;
            $this->demoSale(ProductVariant::query()->where('company_id', $company->id)->where('sku', $skus[0])->firstOrFail()->product, self::SALES);
        }

        $hidden = $this->retire($company);
        $onSale = Product::query()->where('company_id', $company->id)->whereNotNull('sale_percent')->count();
        // A starting catalogue isn't news for customers.
        Product::query()->where('company_id', $company->id)->whereNull('announced_at')->toBase()->update(['announced_at' => now()]);
        $this->command?->info("ANA Shop catalogue: {$added} products added, photos updated on {$refreshed}, {$hidden} fresh food products hidden, {$onSale} on sale, for {$company->name}.");
        $this->seedContent($company, $this->articles());
    }

    private function category(int $companyId, string $name): ProductCategory
    {
        return ProductCategory::query()->where('company_id', $companyId)->whereNull('parent_id')->where('name', $name)->first()
            ?? ProductCategory::query()->forceCreate(['company_id' => $companyId, 'name' => $name]);
    }

    /** Only from an old demo category, so a category staff chose is left alone. */
    private function moveCategory(Product $product, string $name): void
    {
        if ($product->category?->name !== $name && in_array($product->category?->name, self::OLD_CATEGORIES, true)) {
            $product->forceFill(['category_id' => $this->category($product->company_id, $name)->id])->save();
        }
    }

    private function retire(Company $company): int
    {
        $products = Product::query()->where('company_id', $company->id)->where('web_visible', true)
            ->whereIn('id', ProductVariant::query()->where('company_id', $company->id)->whereIn('sku', self::RETIRED)->select('product_id'))->get();
        $products->each(fn (Product $p) => $p->forceFill(['web_visible' => false, 'featured' => false, 'sale_percent' => null, 'sale_starts_on' => null, 'sale_ends_on' => null])->save());
        StoreArticle::query()->where('company_id', $company->id)->whereIn('title', self::RETIRED_ARTICLES)->whereNotNull('published_at')
            ->get()->each(fn (StoreArticle $a) => $a->forceFill(['published_at' => null])->save());

        return $products->count();
    }

    /**
     * @return list<array{title: string, category: string, excerpt: string, cover: string, body: string}>
     */
    private function articles(): array
    {
        return [
            [
                'title' => 'How to Store Rice, Flour and Sugar', 'category' => 'Tips', 'cover' => 'staple-white-sugar',
                'excerpt' => 'Keep pantry staples dry, fresh and free of insects with a few simple habits.',
                'body' => "Dry staples keep for months when air, heat and moisture stay out.\n\n## Use airtight containers\nMove rice, flour and sugar out of opened bags and into containers with a tight lid. Write the best-before date on the lid.\n\n## Cool, dark and dry\nA cupboard away from the stove is best. Keep containers off the floor.\n\n## Keep insects out\nFreeze new flour or rice for three to four days before storing it if weevils have been a problem. Wipe shelves clean before you refill.\n\n## First in, first out\nPut new packets at the back and use the older ones first.\n\n## If sugar goes hard\nBreak it up with a fork, or leave a slice of bread in the container overnight to soften brown sugar.",
            ],
            [
                'title' => 'A Simple Weekly Pantry Checklist', 'category' => 'Guide', 'cover' => 'pantry-rigatoni',
                'excerpt' => 'Keep these staples on hand and a quick dinner is never far away.',
                'body' => "A well-stocked pantry saves trips to the shop and makes weeknight cooking easier.\n\n## The basics\n- Rice, noodles and pasta\n- Plain flour and sugar\n- Cooking oil\n- Tinned tuna, chickpeas and corn\n- Coconut milk\n- Salt, chilli sauce and a few favourite spices\n\n## For breakfast\nMuesli, honey, tea and coffee cover most mornings.\n\n## Check before you shop\nLook at best-before dates and move older items to the front. Write a list from what is running low, and shop the list.\n\n## Store well\nKeep opened flour, rice and nuts in airtight containers in a cool, dry spot.",
            ],
            [
                'title' => 'Five Ways to Make Instant Noodles a Meal', 'category' => 'Recipes', 'cover' => 'noodle-spicy-ramen',
                'excerpt' => 'A packet of noodles, ten minutes and a few things from the cupboard.',
                'body' => "Instant noodles are a good start. These small additions turn them into dinner.\n\n## 1. Add an egg\nCrack it into the simmering broth for the last two minutes, or top the bowl with a boiled egg.\n\n## 2. Coconut curry\nReplace half the water with coconut milk and stir in a teaspoon of curry powder.\n\n## 3. Tuna and corn\nDrain a tin of each and warm them through with the noodles.\n\n## 4. Stir-fried\nCook the noodles a minute less than the packet says, drain, then fry them with oil, chilli sauce and any vegetables you have.\n\n## 5. Go easy on the salt\nUse half the seasoning sachet and add garlic, chilli or a squeeze of lemon for flavour.",
            ],
            [
                'title' => 'A 20-Minute Kitchen Clean', 'category' => 'Tips', 'cover' => 'clean-cloths',
                'excerpt' => 'A quick routine, in the right order, with supplies you already have.',
                'body' => "Work from top to bottom so crumbs land where you haven't cleaned yet.\n\n## Minutes 1 to 5: clear\nPut things away, stack the dishes and fill the sink with hot, soapy water.\n\n## Minutes 5 to 12: benches and stove\nSpray all-purpose cleaner and leave it for a minute while you wash up. Wipe with a microfibre cloth, then a dry one.\n\n## Minutes 12 to 16: sink and taps\nScrub with the rough side of a sponge, rinse and dry the taps so they don't spot.\n\n## Minutes 16 to 20: floor\nSweep towards the door and finish with a damp mop.\n\n## Stay safe\nRead the label, open a window, and never mix cleaning products, above all bleach with anything else.",
            ],
        ];
    }

    /**
     * Each variant: [SKU, options, price, net content quantity, content unit (g, kg, ml, l, ea)].
     *
     * @return list<array<string, mixed>>
     */
    private function products(): array
    {
        $one = fn (string $sku, float $price, ?float $qty = null, ?string $unit = null) => [[$sku, [], $price, $qty, $unit]];
        $au = 'Product of Australia';

        return [
            // Rice & Staples
            ['name' => 'Jasmine Rice', 'category' => 'Rice & Staples', 'featured' => true, 'photo' => 'staple-jasmine-rice', 'origin' => 'Product of Thailand', 'ingredients' => 'Jasmine rice.',
                'description' => 'Soft, fragrant long-grain rice for everyday meals.', 'variants' => [['ANAS-RJS-1K', ['Size' => '1 kg'], 3.90, 1, 'kg'], ['ANAS-RJS-5K', ['Size' => '5 kg'], 14.90, 5, 'kg'], ['ANAS-RJS-10K', ['Size' => '10 kg'], 27.90, 10, 'kg']]],
            ['name' => 'Basmati Rice', 'category' => 'Rice & Staples', 'photo' => 'pantry-basmati-rice', 'origin' => 'Product of India', 'ingredients' => 'Basmati rice.',
                'description' => 'Long-grain aged basmati that cooks up light and fluffy.', 'variants' => [['ANAS-RIC-1K', ['Size' => '1 kg'], 4.50, 1, 'kg'], ['ANAS-RIC-5K', ['Size' => '5 kg'], 17.90, 5, 'kg']]],
            ['name' => 'Red & Wild Rice Mix', 'category' => 'Rice & Staples', 'photo' => 'staple-red-rice', 'origin' => 'Packed in Australia from imported ingredients', 'ingredients' => 'Brown rice, red rice, wild rice.',
                'description' => 'A nutty mix of red, brown and wild rice. Cooks in about 35 minutes.', 'variants' => $one('ANAS-RRW-1K', 6.90, 1, 'kg')],
            ['name' => 'White Sugar', 'category' => 'Rice & Staples', 'featured' => true, 'photo' => 'staple-white-sugar', 'origin' => $au, 'ingredients' => 'Sugar.',
                'description' => 'Fine white sugar for tea, coffee, cooking and baking.', 'variants' => [['ANAS-SUG-1K', ['Size' => '1 kg'], 2.20, 1, 'kg'], ['ANAS-SUG-2K', ['Size' => '2 kg'], 3.90, 2, 'kg']]],
            ['name' => 'Plain Flour', 'category' => 'Rice & Staples', 'photo' => 'pantry-flour', 'origin' => $au, 'ingredients' => 'Wheat flour.', 'allergens' => 'Contains gluten (wheat).',
                'description' => 'All-purpose flour for cakes, sauces and pastry.', 'variants' => $one('ANAS-FLR-2K', 3.50, 2, 'kg')],
            ['name' => 'Free Range Eggs', 'category' => 'Rice & Staples', 'featured' => true, 'photo' => 'dairy-eggs-bowl', 'origin' => $au, 'allergens' => 'Contains egg.',
                'description' => 'Large free range eggs, 700 g per dozen.', 'variants' => [['ANAS-EGG-6', ['Pack' => '6 eggs'], 4.20, 6, 'ea'], ['ANAS-EGG-12', ['Pack' => '12 eggs'], 7.50, 12, 'ea']]],
            ['name' => 'Cage Free Eggs Tray', 'category' => 'Rice & Staples', 'photo' => 'dairy-eggs-tray', 'origin' => $au, 'allergens' => 'Contains egg.',
                'description' => 'A tray of 30 cage free eggs for big families and bakers.', 'variants' => $one('ANAS-EGG-30', 14.90, 30, 'ea')],
            ['name' => 'Sweet Corn Kernels', 'category' => 'Rice & Staples', 'photo' => 'staple-corn', 'origin' => 'Product of Thailand', 'ingredients' => 'Corn kernels, water, salt.',
                'description' => 'Tinned corn kernels in water, ready to heat and serve. Photo shows the ingredient.', 'variants' => $one('ANAS-CRN-420', 1.90, 420, 'g')],
            ['name' => 'Chickpeas', 'category' => 'Rice & Staples', 'photo' => 'staple-chickpeas', 'origin' => 'Product of Italy', 'ingredients' => 'Chickpeas, water, salt.',
                'description' => 'Tinned chickpeas for curries, salads and snacks. Drain and rinse before use.', 'variants' => $one('ANAS-CPE-400', 1.60, 400, 'g')],
            ['name' => 'Tuna Chunks', 'category' => 'Rice & Staples', 'photo' => 'staple-tuna', 'origin' => 'Product of Thailand', 'ingredients' => 'Tuna, spring water, salt.', 'allergens' => 'Contains fish.',
                'description' => 'Tinned tuna in spring water for rice, sandwiches and salads.', 'variants' => [['ANAS-TUN-185', ['Pack' => '185 g tin'], 2.90, 185, 'g'], ['ANAS-TUN-4PK', ['Pack' => '4 × 185 g tins'], 10.50, 740, 'g']]],
            ['name' => 'Raw Honey', 'category' => 'Rice & Staples', 'photo' => 'pantry-honey', 'origin' => $au, 'ingredients' => 'Honey.',
                'description' => 'Unheated, unfiltered honey from local beekeepers.', 'variants' => $one('ANAS-HON-500', 11.90, 500, 'g')],
            ['name' => 'Toasted Muesli', 'category' => 'Rice & Staples', 'photo' => 'pantry-muesli', 'ingredients' => 'Rolled oats, almonds, coconut, honey, sunflower oil, pepitas, sultanas.', 'allergens' => 'Contains gluten (oats), tree nuts. May contain sesame.',
                'description' => 'Crunchy oat clusters with nuts and seeds, lightly sweetened with honey.', 'variants' => $one('ANAS-MUE-750', 6.90, 750, 'g')],
            ['name' => 'Sardines in Oil', 'category' => 'Rice & Staples', 'featured' => true, 'photo' => 'staple-sardines', 'origin' => 'Product of Morocco', 'ingredients' => 'Sardines, sunflower oil, salt.', 'allergens' => 'Contains fish.',
                'description' => 'Whole sardines in a pull-tab tin. Serve on toast or stir through rice and sambal.', 'variants' => [['ANAS-SRD-125', ['Pack' => '125 g tin'], 2.50, 125, 'g'], ['ANAS-SRD-4PK', ['Pack' => '4 × 125 g tins'], 8.90, 500, 'g']]],
            ['name' => 'Smooth Peanut Butter', 'category' => 'Rice & Staples', 'photo' => 'staple-peanut-butter', 'origin' => 'Packed in Australia from imported ingredients', 'ingredients' => 'Roasted peanuts, vegetable oil, sugar, salt.', 'allergens' => 'Contains peanuts.',
                'description' => 'Creamy peanut butter for toast, satay sauce and baking.', 'variants' => $one('ANAS-PNB-375', 4.50, 375, 'g')],
            ['name' => 'Strawberry Jam', 'category' => 'Rice & Staples', 'photo' => 'staple-strawberry-jam', 'origin' => 'Product of Australia', 'ingredients' => 'Strawberries, sugar, pectin, citric acid.',
                'description' => 'Sweet strawberry jam with whole fruit pieces, for toast, scones and pancakes.', 'variants' => $one('ANAS-JAM-500', 4.20, 500, 'g')],
            ['name' => 'Sweetened Condensed Milk', 'category' => 'Rice & Staples', 'photo' => 'staple-condensed-milk', 'origin' => 'Product of Malaysia', 'ingredients' => 'Milk, sugar.', 'allergens' => 'Contains milk.',
                'description' => 'Thick, sweet milk for coffee, desserts and pancakes. Serving suggestion shown.', 'variants' => $one('ANAS-CDM-395', 3.60, 395, 'g')],

            // Noodles & Pasta
            ['name' => 'Instant Fried Noodles', 'category' => 'Noodles & Pasta', 'featured' => true, 'photo' => 'noodle-instant-fried', 'origin' => 'Product of Indonesia', 'ingredients' => 'Wheat flour, palm oil, salt, sweet soy sauce, onion, chilli, sesame oil.', 'allergens' => 'Contains gluten (wheat), soy and sesame.',
                'description' => 'Stir-fry style instant noodles with seasoning sachets. Ready in three minutes. Serving suggestion shown.', 'variants' => [['ANAS-INF-5', ['Pack' => '5 pack'], 4.50, 425, 'g'], ['ANAS-INF-40', ['Pack' => 'Box of 40'], 31.90, 3.4, 'kg']]],
            ['name' => 'Chicken Noodle Soup', 'category' => 'Noodles & Pasta', 'photo' => 'noodle-instant-soup', 'origin' => 'Product of Indonesia', 'ingredients' => 'Wheat flour, palm oil, salt, chicken flavour, garlic, onion, spices.', 'allergens' => 'Contains gluten (wheat) and soy.',
                'description' => 'Instant noodles in a savoury chicken-flavour broth. Serving suggestion shown.', 'variants' => [['ANAS-INS-5', ['Pack' => '5 pack'], 4.50, 375, 'g'], ['ANAS-INS-40', ['Pack' => 'Box of 40'], 31.90, 3, 'kg']]],
            ['name' => 'Spicy Ramen', 'category' => 'Noodles & Pasta', 'photo' => 'noodle-spicy-ramen', 'origin' => 'Product of Korea', 'ingredients' => 'Wheat flour, palm oil, chilli, salt, garlic, soy sauce powder, mushroom.', 'allergens' => 'Contains gluten (wheat) and soy.',
                'description' => 'Thick, chewy instant ramen with a hot chilli broth. Serving suggestion shown.', 'variants' => $one('ANAS-RAM-4', 6.90, 480, 'g')],
            ['name' => 'Egg Noodles', 'category' => 'Noodles & Pasta', 'photo' => 'pantry-egg-noodles', 'ingredients' => 'Wheat flour, egg (8%), salt.', 'allergens' => 'Contains gluten (wheat) and egg.',
                'description' => 'Thin egg noodles for stir-fries and soups. Ready in four minutes.', 'variants' => $one('ANAS-NOD-400', 2.90, 400, 'g')],
            ['name' => 'Spaghetti', 'category' => 'Noodles & Pasta', 'photo' => 'noodle-spaghetti', 'origin' => 'Product of Italy', 'ingredients' => 'Durum wheat semolina, water.', 'allergens' => 'Contains gluten (wheat).',
                'description' => 'Classic durum wheat spaghetti. Cooks in nine minutes.', 'variants' => $one('ANAS-SPA-500', 2.20, 500, 'g')],
            ['name' => 'Rigatoni', 'category' => 'Noodles & Pasta', 'photo' => 'pantry-rigatoni', 'origin' => 'Product of Italy', 'ingredients' => 'Durum wheat semolina, water.', 'allergens' => 'Contains gluten (wheat).',
                'description' => 'Bronze-cut rigatoni that holds rich sauces.', 'variants' => $one('ANAS-RIG-500', 2.90, 500, 'g')],

            // Sauces & Spices
            ['name' => 'Tomato Chilli Sauce', 'category' => 'Sauces & Spices', 'featured' => true, 'photo' => 'sauce-chilli', 'origin' => 'Product of Indonesia', 'ingredients' => 'Tomato, chilli (18%), sugar, garlic, vinegar, salt.',
                'description' => 'A sweet and spicy sauce for noodles, eggs and fried snacks. Serving suggestion shown.', 'variants' => $one('ANAS-CHS-340', 3.90, 340, 'ml')],
            ['name' => 'Extra Virgin Olive Oil', 'category' => 'Sauces & Spices', 'photo' => 'pantry-olive-oil', 'origin' => $au, 'ingredients' => 'Extra virgin olive oil.',
                'description' => 'Cold-pressed, fruity and peppery. For dressings and cooking.', 'variants' => [['ANAS-OIL-500', ['Size' => '500 mL'], 9.90, 500, 'ml'], ['ANAS-OIL-1L', ['Size' => '1 L'], 17.90, 1, 'l']]],
            ['name' => 'Coconut Oil', 'category' => 'Sauces & Spices', 'photo' => 'sauce-coconut-oil', 'origin' => 'Product of the Philippines', 'ingredients' => 'Coconut oil.',
                'description' => 'Virgin coconut oil for frying, baking and curries. Solid below 24°C.', 'variants' => $one('ANAS-COO-500', 8.90, 500, 'ml')],
            ['name' => 'Coconut Milk', 'category' => 'Sauces & Spices', 'photo' => 'sauce-coconut-milk', 'origin' => 'Product of Thailand', 'ingredients' => 'Coconut extract, water.',
                'description' => 'Rich tinned coconut milk for curries, rice and desserts. Photo shows the ingredient.', 'variants' => [['ANAS-CCM-400', ['Pack' => '400 mL tin'], 2.20, 400, 'ml'], ['ANAS-CCM-6PK', ['Pack' => '6 × 400 mL tins'], 11.90, 2.4, 'l']]],
            ['name' => 'Sea Salt', 'category' => 'Sauces & Spices', 'photo' => 'sauce-sea-salt', 'origin' => $au, 'ingredients' => 'Sea salt.',
                'description' => 'Flaky sea salt for cooking and at the table.', 'variants' => $one('ANAS-SLT-500', 2.50, 500, 'g')],
            ['name' => 'Chilli Powder', 'category' => 'Sauces & Spices', 'photo' => 'sauce-chilli-powder', 'origin' => 'Product of India', 'ingredients' => 'Dried chilli.',
                'description' => 'Hot ground chilli with a bright red colour.', 'variants' => $one('ANAS-CHI-100', 3.50, 100, 'g')],
            ['name' => 'Curry Powder', 'category' => 'Sauces & Spices', 'photo' => 'sauce-curry-powder', 'origin' => 'Packed in Australia from imported ingredients', 'ingredients' => 'Coriander, turmeric, cumin, chilli, fenugreek, black pepper, cinnamon.',
                'description' => 'A warm, medium-hot blend for curries, soups and marinades.', 'variants' => $one('ANAS-CUR-100', 3.90, 100, 'g')],
            ['name' => 'Cinnamon Sticks', 'category' => 'Sauces & Spices', 'photo' => 'sauce-cinnamon', 'origin' => 'Product of Indonesia', 'ingredients' => 'Cinnamon.',
                'description' => 'Whole cinnamon quills for curries, tea and baking.', 'variants' => $one('ANAS-CIN-50', 3.50, 50, 'g')],
            ['name' => 'Soup & Stew Seasoning', 'category' => 'Sauces & Spices', 'photo' => 'sauce-soup-herbs', 'origin' => 'Packed in Australia from imported ingredients', 'ingredients' => 'Coriander seeds, rosemary, thyme, chilli flakes, mustard seeds.', 'allergens' => 'May contain mustard and sesame.',
                'description' => 'Dried herbs, seeds and chilli to simmer in soups and stews.', 'variants' => $one('ANAS-SST-60', 3.20, 60, 'g')],
            ['name' => 'Whole Spice Selection', 'category' => 'Sauces & Spices', 'photo' => 'pantry-spices', 'origin' => 'Packed in Australia from imported ingredients',
                'ingredients' => 'Cumin seeds, coriander seeds, black peppercorns, cinnamon quills, cloves, cardamom, dried chillies.',
                'description' => 'Seven whole spices in reusable jars, to toast and grind as you cook.', 'variants' => $one('ANAS-SPC-SET', 19.90, 7, 'ea')],
            ['name' => 'Sweet Soy Sauce (Kecap Manis)', 'category' => 'Sauces & Spices', 'featured' => true, 'photo' => 'sauce-kecap-manis', 'origin' => 'Product of Indonesia', 'ingredients' => 'Palm sugar, water, soy beans, salt, wheat.', 'allergens' => 'Contains gluten (wheat) and soy.',
                'description' => 'Thick, dark and sweet. A must for nasi goreng, satay and fried noodles. Serving suggestion shown.', 'variants' => [['ANAS-KCM-275', ['Size' => '275 mL'], 3.90, 275, 'ml'], ['ANAS-KCM-600', ['Size' => '600 mL'], 6.90, 600, 'ml']]],
            ['name' => 'Soy Sauce', 'category' => 'Sauces & Spices', 'photo' => 'sauce-soy', 'origin' => 'Product of Indonesia', 'ingredients' => 'Water, soy beans, wheat, salt.', 'allergens' => 'Contains gluten (wheat) and soy.',
                'description' => 'Salty, savoury soy sauce for stir-fries, marinades and dipping, in an easy-pour bottle.', 'variants' => $one('ANAS-SOY-250', 2.90, 250, 'ml')],
            ['name' => 'Vegetable Oil', 'category' => 'Sauces & Spices', 'featured' => true, 'photo' => 'sauce-vegetable-oil', 'origin' => 'Packed in Australia from imported ingredients', 'ingredients' => 'Vegetable oil.',
                'description' => 'Light, neutral oil for deep-frying, stir-fries and baking.', 'variants' => [['ANAS-VGO-2L', ['Size' => '2 L'], 8.50, 2, 'l'], ['ANAS-VGO-5L', ['Size' => '5 L'], 18.90, 5, 'l']]],

            // Snacks & Biscuits
            ['name' => 'Sea Salt Potato Chips', 'category' => 'Snacks & Biscuits', 'featured' => true, 'photo' => 'snack-chips', 'ingredients' => 'Potatoes, sunflower oil, sea salt.',
                'description' => 'Thick-cut kettle chips with a crunch.', 'variants' => $one('ANAS-CHP-150', 3.50, 150, 'g')],
            ['name' => 'Crispy Potato Crisps', 'category' => 'Snacks & Biscuits', 'photo' => 'snack-crisps', 'ingredients' => 'Potatoes, vegetable oil, salt.',
                'description' => 'Thin golden crisps, lightly salted, in a share bag.', 'variants' => $one('ANAS-CRS-175', 3.20, 175, 'g')],
            ['name' => 'Popcorn', 'category' => 'Snacks & Biscuits', 'photo' => 'snack-popcorn', 'ingredients' => 'Popping corn, sunflower oil, salt.',
                'description' => 'Light, crunchy popcorn with a pinch of salt.', 'variants' => $one('ANAS-POP-100', 2.90, 100, 'g')],
            ['name' => 'Choc Chip Cookies', 'category' => 'Snacks & Biscuits', 'featured' => true, 'photo' => 'bakery-choc-chip-cookies', 'ingredients' => 'Wheat flour, butter, sugar, chocolate chips (20%), eggs, vanilla, salt.', 'allergens' => 'Contains gluten (wheat), milk, egg and soy.',
                'description' => 'Crunchy biscuits with plenty of chocolate chips. Six in a pack.', 'variants' => $one('ANAS-CCC-6', 5.50, 6, 'ea')],
            ['name' => 'Double Choc Chunk Cookies', 'category' => 'Snacks & Biscuits', 'photo' => 'bakery-choc-chunk-cookies', 'ingredients' => 'Wheat flour, butter, dark chocolate (25%), brown sugar, eggs, cocoa, salt.', 'allergens' => 'Contains gluten (wheat), milk, egg and soy.',
                'description' => 'Big, gooey cookies with chunks of dark chocolate. Four in a pack.', 'variants' => $one('ANAS-DCC-4', 6.50, 4, 'ea')],
            ['name' => 'Roasted Peanuts in Shell', 'category' => 'Snacks & Biscuits', 'photo' => 'snack-peanuts', 'origin' => $au, 'ingredients' => 'Peanuts.', 'allergens' => 'Contains peanuts.',
                'description' => 'Peanuts roasted in the shell. Crack and snack.', 'variants' => $one('ANAS-PNT-500', 4.90, 500, 'g')],
            ['name' => 'Roasted Mixed Nuts', 'category' => 'Snacks & Biscuits', 'photo' => 'snack-mixed-nuts', 'origin' => 'Packed in Australia from imported ingredients', 'ingredients' => 'Almonds, hazelnuts, pistachios, pine nuts.', 'allergens' => 'Contains tree nuts. May contain peanuts.',
                'description' => 'Almonds, hazelnuts, pistachios and more, roasted until crunchy.', 'variants' => $one('ANAS-MXN-300', 9.90, 300, 'g')],
            ['name' => 'Natural Almonds', 'category' => 'Snacks & Biscuits', 'photo' => 'snack-almonds', 'gst' => false, 'origin' => $au, 'ingredients' => 'Almonds.', 'allergens' => 'Contains tree nuts.',
                'description' => 'Raw Australian almonds. Store in the fridge to keep them fresh.', 'variants' => $one('ANAS-ALM-500', 12.90, 500, 'g')],
            ['name' => 'Gummy Bears', 'category' => 'Snacks & Biscuits', 'photo' => 'snack-gummy-bears', 'ingredients' => 'Glucose syrup, sugar, gelatine, citric acid, fruit flavours, colours.',
                'description' => 'Soft, fruity gummies in five colours.', 'variants' => $one('ANAS-GUM-200', 2.90, 200, 'g')],
            ['name' => 'Sour Gummy Worms', 'category' => 'Snacks & Biscuits', 'photo' => 'snack-gummy-worms', 'ingredients' => 'Glucose syrup, sugar, gelatine, citric acid, fruit flavours, colours.',
                'description' => 'Chewy worms with a sour sugar coating.', 'variants' => $one('ANAS-SWM-200', 2.90, 200, 'g')],
            ['name' => 'Candy-Coated Chocolates', 'category' => 'Snacks & Biscuits', 'photo' => 'snack-choc-candy', 'ingredients' => 'Sugar, milk solids, cocoa butter, cocoa mass, starch, colours.', 'allergens' => 'Contains milk. May contain peanuts and tree nuts.',
                'description' => 'Milk chocolate drops in a crisp, colourful sugar shell.', 'variants' => $one('ANAS-CCD-250', 4.50, 250, 'g')],
            ['name' => 'Swirl Lollipops', 'category' => 'Snacks & Biscuits', 'photo' => 'snack-lollipop', 'ingredients' => 'Sugar, glucose syrup, citric acid, flavours, colours.',
                'description' => 'Big fruit-flavour swirl lollipops. Three in a pack.', 'variants' => $one('ANAS-LOL-3', 3.50, 3, 'ea')],
            ['name' => 'Dark Chocolate Pieces', 'category' => 'Snacks & Biscuits', 'photo' => 'snack-dark-chocolate', 'ingredients' => 'Cocoa mass, sugar, cocoa butter, soy lecithin.', 'allergens' => 'Contains soy. May contain milk and tree nuts.',
                'description' => 'Broken dark chocolate, for snacking or melting.', 'variants' => $one('ANAS-DKC-200', 5.50, 200, 'g')],
            ['name' => 'Assorted Chocolates', 'category' => 'Snacks & Biscuits', 'photo' => 'snack-chocolates', 'ingredients' => 'Milk chocolate, dark chocolate, cream, sugar, hazelnuts, butter.', 'allergens' => 'Contains milk, tree nuts and soy.',
                'description' => 'A box of milk and dark truffles and pralines.', 'variants' => $one('ANAS-CHO-200', 14.90, 200, 'g')],
            ['name' => 'Prawn Crackers', 'category' => 'Snacks & Biscuits', 'featured' => true, 'photo' => 'snack-prawn-crackers', 'origin' => 'Product of Indonesia', 'ingredients' => 'Tapioca starch, prawn (12%), vegetable oil, salt, sugar.', 'allergens' => 'Contains crustacea.',
                'description' => 'Light, crunchy prawn crackers, ready to eat with rice, soup or on their own.', 'variants' => $one('ANAS-PRC-100', 2.90, 100, 'g')],
            ['name' => 'Round Crackers', 'category' => 'Snacks & Biscuits', 'photo' => 'snack-crackers', 'origin' => 'Product of Malaysia', 'ingredients' => 'Wheat flour, palm oil, sugar, salt, raising agents.', 'allergens' => 'Contains gluten (wheat).',
                'description' => 'Crisp, lightly salted crackers for cheese, dips and lunch boxes.', 'variants' => $one('ANAS-CRK-250', 2.80, 250, 'g')],

            // Drinks
            ['name' => 'Instant Coffee', 'category' => 'Drinks', 'featured' => true, 'photo' => 'drink-instant-coffee', 'gst' => false, 'ingredients' => '100% coffee.',
                'description' => 'Smooth, medium-roast instant coffee granules. Add hot water, and milk if you like. Serving suggestion shown.', 'variants' => $one('ANAS-ICO-200', 9.90, 200, 'g')],
            ['name' => 'Coffee Beans', 'category' => 'Drinks', 'photo' => 'pantry-coffee-beans', 'gst' => false, 'ingredients' => '100% arabica coffee beans.',
                'description' => 'A medium roast with chocolate and caramel notes. Roasted in small batches.', 'variants' => [['ANAS-COF-250', ['Size' => '250 g'], 12.90, 250, 'g'], ['ANAS-COF-1K', ['Size' => '1 kg'], 39.90, 1, 'kg']]],
            ['name' => '3-in-1 Milk Tea', 'category' => 'Drinks', 'photo' => 'drink-milk-tea', 'gst' => false, 'ingredients' => 'Sugar, creamer (glucose syrup, coconut oil, milk protein), black tea powder.', 'allergens' => 'Contains milk.',
                'description' => 'Tea, creamer and sugar in one sachet: just add hot water. Box of 20. Serving suggestion shown.', 'variants' => $one('ANAS-MTE-20', 7.90, 20, 'ea')],
            ['name' => 'Tea Bags', 'category' => 'Drinks', 'photo' => 'drink-tea-bags', 'gst' => false, 'origin' => 'Packed in Australia from imported ingredients', 'ingredients' => 'Black tea.',
                'description' => 'Everyday black tea, strong enough for milk.', 'variants' => [['ANAS-TBG-50', ['Pack' => '50 bags'], 3.50, 50, 'ea'], ['ANAS-TBG-100', ['Pack' => '100 bags'], 5.90, 100, 'ea']]],
            ['name' => 'English Breakfast Tea', 'category' => 'Drinks', 'photo' => 'pantry-tea', 'gst' => false, 'ingredients' => 'Black tea.',
                'description' => 'A strong, malty loose-leaf tea. Good with milk.', 'variants' => $one('ANAS-TEA-EB', 6.50, 200, 'g')],
            ['name' => 'Drinking Chocolate', 'category' => 'Drinks', 'photo' => 'drink-hot-chocolate', 'gst' => false, 'ingredients' => 'Sugar, cocoa powder (25%), salt.', 'allergens' => 'May contain milk.',
                'description' => 'Creamy cocoa powder mix for hot or cold milk. Serving suggestion shown.', 'variants' => $one('ANAS-DCH-400', 6.50, 400, 'g')],
            ['name' => 'Long Life Full Cream Milk', 'category' => 'Drinks', 'featured' => true, 'photo' => 'drink-long-life-milk', 'gst' => false, 'origin' => $au, 'ingredients' => 'Milk.', 'allergens' => 'Contains milk.',
                'description' => 'UHT milk that keeps in the cupboard until opened.', 'variants' => [['ANAS-UHT-1', ['Pack' => '1 L'], 1.90, 1, 'l'], ['ANAS-UHT-12', ['Pack' => '12 × 1 L'], 20.90, 12, 'l']]],
            ['name' => 'Mango Drink', 'category' => 'Drinks', 'photo' => 'drink-mango', 'ingredients' => 'Water, mango purée (20%), sugar, citric acid, vitamin C.',
                'description' => 'A sweet mango fruit drink. Shake well and serve cold.', 'variants' => $one('ANAS-MGD-1L', 3.50, 1, 'l')],
            ['name' => 'Orange Cordial', 'category' => 'Drinks', 'photo' => 'drink-orange-cordial', 'ingredients' => 'Sugar, water, orange juice (25%), citric acid, natural flavour.',
                'description' => 'Mix one part cordial with four parts cold water. Serving suggestion shown.', 'variants' => $one('ANAS-ORC-1L', 4.50, 1, 'l')],
            ['name' => 'Sparkling Lemonade', 'category' => 'Drinks', 'photo' => 'drink-lemonade', 'ingredients' => 'Sparkling water, cane sugar, lemon juice (10%), lime juice, natural mint flavour.',
                'description' => 'Lightly sweetened with real lemon and lime. Four 330 mL bottles.', 'variants' => $one('ANAS-LEM-4PK', 6.90, 1320, 'ml')],
            ['name' => 'Lemon Iced Tea', 'category' => 'Drinks', 'photo' => 'drink-iced-tea', 'ingredients' => 'Water, black tea, cane sugar, lemon juice, lime juice.',
                'description' => 'Brewed black tea with lemon and lime. Serve over ice.', 'variants' => $one('ANAS-ICT-1L', 3.90, 1, 'l')],
            ['name' => 'Spring Water', 'category' => 'Drinks', 'featured' => true, 'photo' => 'drink-spring-water', 'gst' => false, 'origin' => $au, 'ingredients' => 'Spring water.',
                'description' => 'Still Australian spring water.', 'variants' => [['ANAS-WAT-1', ['Pack' => '600 mL bottle'], 1.50, 600, 'ml'], ['ANAS-WAT-24', ['Pack' => '24 × 600 mL'], 15.90, 14.4, 'l']]],

            // Personal Care
            ['name' => 'Mint Toothpaste', 'category' => 'Personal Care', 'featured' => true, 'photo' => 'care-toothpaste',
                'description' => 'Fresh mint fluoride toothpaste, 110 g. Toothbrush sold separately.', 'variants' => $one('ANAS-TPS-110', 3.50, 110, 'g')],
            ['name' => 'Bamboo Toothbrushes', 'category' => 'Personal Care', 'photo' => 'care-toothbrush',
                'description' => 'Soft bristles on a bamboo handle. Four in a pack.', 'variants' => $one('ANAS-TBR-4', 7.90, 4, 'ea')],
            ['name' => 'Hand Wash', 'category' => 'Personal Care', 'photo' => 'care-hand-wash',
                'description' => 'A mild pump hand wash for the kitchen or bathroom.', 'variants' => $one('ANAS-HWS-500', 3.90, 500, 'ml')],
            ['name' => 'Hand & Body Cream', 'category' => 'Personal Care', 'photo' => 'care-body-cream',
                'description' => 'A light daily moisturiser that sinks in quickly.', 'variants' => $one('ANAS-HBC-150', 6.90, 150, 'ml')],
            ['name' => 'Hair Gel', 'category' => 'Personal Care', 'photo' => 'care-hair-gel',
                'description' => 'Firm hold without the flakes, in a 250 mL jar.', 'variants' => $one('ANAS-HGL-250', 5.50, 250, 'ml')],
            ['name' => 'Hair Oil', 'category' => 'Personal Care', 'photo' => 'care-hair-oil',
                'description' => 'A lightweight oil to smooth and add shine. Dropper bottle.', 'variants' => $one('ANAS-HOL-100', 8.90, 100, 'ml')],
            ['name' => 'Olive Oil Soap Bar', 'category' => 'Personal Care', 'photo' => 'home-olive-soap', 'ingredients' => 'Olive oil, water, sodium hydroxide, green clay.',
                'description' => 'A mild, unscented soap for sensitive skin.', 'variants' => $one('ANAS-SOP-OLV', 5.50, 1, 'ea')],
            ['name' => 'Handmade Lavender Soap', 'category' => 'Personal Care', 'photo' => 'home-lavender-soap', 'ingredients' => 'Olive oil, coconut oil, shea butter, lavender essential oil.',
                'description' => 'Gentle cold-process soap bars scented with lavender. Three bars.', 'variants' => $one('ANAS-SOP-LAV', 12.90, 3, 'ea')],
            ['name' => 'Charcoal & Clay Soap Trio', 'category' => 'Personal Care', 'photo' => 'home-soap-stack', 'ingredients' => 'Coconut oil, olive oil, activated charcoal, kaolin clay, essential oils.',
                'description' => 'Charcoal, white clay and pink clay soaps in one pack.', 'variants' => $one('ANAS-SOP-TRI', 13.90, 3, 'ea')],
            ['name' => 'Daily Shampoo', 'category' => 'Personal Care', 'featured' => true, 'photo' => 'care-shampoo',
                'description' => 'Gentle shampoo for everyday use, for all hair types, in a pump bottle.', 'variants' => [['ANAS-SHP-400', ['Size' => '400 mL'], 6.90, 400, 'ml'], ['ANAS-SHP-900', ['Size' => '900 mL'], 12.90, 900, 'ml']]],
            ['name' => 'Hair Conditioner', 'category' => 'Personal Care', 'photo' => 'care-conditioner',
                'description' => 'Lightweight conditioner that leaves hair soft and easy to comb.', 'variants' => $one('ANAS-CNR-350', 6.90, 350, 'ml')],
            ['name' => 'Cotton Buds', 'category' => 'Personal Care', 'photo' => 'care-cotton-buds',
                'description' => 'Soft cotton tips on bamboo sticks. 200 per pack.', 'variants' => $one('ANAS-CTB-200', 2.50, 200, 'ea')],
            ['name' => 'Cotton Balls', 'category' => 'Personal Care', 'photo' => 'care-cotton-balls',
                'description' => 'Soft, absorbent cotton balls for make-up and first aid. 100 per bag.', 'variants' => $one('ANAS-CTN-100', 2.90, 100, 'ea')],
            ['name' => 'Adhesive Plasters', 'category' => 'Personal Care', 'photo' => 'care-plasters',
                'description' => 'Flexible fabric strips for small cuts and grazes. 40 per box.', 'variants' => $one('ANAS-PLS-40', 3.90, 40, 'ea')],
            ['name' => 'Shaving Razor', 'category' => 'Personal Care', 'photo' => 'care-razor',
                'description' => 'Multi-blade razor with a non-slip handle and a pivoting head.', 'variants' => $one('ANAS-RZR-1', 7.90, 1, 'ea')],
            ['name' => 'Sanitary Pads', 'category' => 'Personal Care', 'photo' => 'care-sanitary-pads', 'gst' => false,
                'description' => 'Soft everyday pads with a secure adhesive back. 20 per pack.', 'variants' => $one('ANAS-PAD-20', 4.50, 20, 'ea')],

            // Laundry & Cleaning
            ['name' => 'Laundry Powder', 'category' => 'Laundry & Cleaning', 'featured' => true, 'photo' => 'clean-laundry-powder',
                'description' => 'Cleans everyday loads in warm or cold water, front and top loaders. Photo shows it in use.', 'variants' => [['ANAS-LPW-1K', ['Size' => '1 kg'], 5.90, 1, 'kg'], ['ANAS-LPW-4K', ['Size' => '4 kg'], 17.90, 4, 'kg']]],
            ['name' => 'Lemon All-Purpose Cleaner', 'category' => 'Laundry & Cleaning', 'photo' => 'clean-lemon-spray',
                'description' => 'Cuts through grease on benches, stoves and sinks, with a fresh lemon scent.', 'variants' => $one('ANAS-LAC-750', 4.50, 750, 'ml')],
            ['name' => 'Glass Cleaner', 'category' => 'Laundry & Cleaning', 'photo' => 'clean-glass-cleaner',
                'description' => 'Streak-free shine for windows and mirrors. Paper towel not included.', 'variants' => $one('ANAS-GLC-750', 3.90, 750, 'ml')],
            ['name' => 'Kitchen Sponges', 'category' => 'Laundry & Cleaning', 'photo' => 'clean-sponges',
                'description' => 'Soft on one side, scourer on the other. Six in a pack.', 'variants' => $one('ANAS-SPG-6', 3.50, 6, 'ea')],
            ['name' => 'Microfibre Cloths', 'category' => 'Laundry & Cleaning', 'photo' => 'clean-cloths',
                'description' => 'Lint-free cloths for dusting and wiping, wet or dry. Four in a pack.', 'variants' => $one('ANAS-MFC-4', 5.90, 4, 'ea')],
            ['name' => 'Disposable Gloves', 'category' => 'Laundry & Cleaning', 'photo' => 'clean-gloves',
                'description' => 'Powder-free nitrile gloves. Box of 100.', 'variants' => $one('ANAS-GLV-100', 12.90, 100, 'ea')],
            ['name' => 'Broom & Dustpan Set', 'category' => 'Laundry & Cleaning', 'featured' => true, 'photo' => 'clean-broom',
                'description' => 'A soft-bristle broom with a wide dustpan for hard floors.', 'variants' => $one('ANAS-BRM-SET', 14.90, 1, 'ea')],
            ['name' => 'Window Squeegee', 'category' => 'Laundry & Cleaning', 'photo' => 'clean-squeegee',
                'description' => 'A rubber blade for shower screens and windows.', 'variants' => $one('ANAS-SQG-EA', 7.90, 1, 'ea')],
            ['name' => 'Spray Bottle', 'category' => 'Laundry & Cleaning', 'photo' => 'home-spray-cleaner',
                'description' => 'A 500 mL trigger spray bottle for cleaners or plants.', 'variants' => $one('ANAS-SPR-500', 3.90, 1, 'ea')],
            ['name' => 'Refillable Cleaner Bottles', 'category' => 'Laundry & Cleaning', 'photo' => 'home-cleaner-bottles',
                'description' => 'Two amber glass spray bottles labelled for kitchen and bathroom. Fill with your own cleaner.', 'variants' => $one('ANAS-HCB-2', 14.90, 2, 'ea')],
            ['name' => 'Laundry Basket', 'category' => 'Laundry & Cleaning', 'photo' => 'home-laundry-basket',
                'description' => 'A sturdy 50 L plastic basket with handles.', 'variants' => $one('ANAS-LBK-50', 12.90, 1, 'ea')],
            ['name' => 'Dishwashing Liquid', 'category' => 'Laundry & Cleaning', 'featured' => true, 'photo' => 'clean-dish-liquid',
                'description' => 'Cuts through grease and rinses clean. A small squeeze is enough for a full sink.', 'variants' => [['ANAS-DWL-500', ['Size' => '500 mL'], 2.90, 500, 'ml'], ['ANAS-DWL-1L', ['Size' => '1 L'], 4.90, 1, 'l']]],
            ['name' => 'Laundry Liquid', 'category' => 'Laundry & Cleaning', 'photo' => 'clean-laundry-liquid',
                'description' => 'Concentrated liquid for top and front loaders. Works in cold water.', 'variants' => [['ANAS-LQD-1L', ['Size' => '1 L'], 7.50, 1, 'l'], ['ANAS-LQD-2L', ['Size' => '2 L'], 12.90, 2, 'l']]],
            ['name' => 'Clothes Pegs', 'category' => 'Laundry & Cleaning', 'photo' => 'clean-pegs',
                'description' => 'Strong plastic pegs with steel springs, in assorted colours. 24 per pack.', 'variants' => $one('ANAS-PEG-24', 3.50, 24, 'ea')],
            ['name' => 'Plastic Bucket', 'category' => 'Laundry & Cleaning', 'photo' => 'clean-bucket',
                'description' => 'A sturdy 10 L bucket for mopping, washing and carrying supplies. Bucket only.', 'variants' => $one('ANAS-BKT-10', 6.90, 1, 'ea')],

            // Household
            ['name' => 'Toilet Paper', 'category' => 'Household', 'featured' => true, 'photo' => 'home-toilet-paper',
                'description' => 'Soft 3-ply toilet paper made from recycled paper.', 'variants' => [['ANAS-TP-12', ['Pack' => '12 rolls'], 8.90, 12, 'ea'], ['ANAS-TP-24', ['Pack' => '24 rolls'], 15.90, 24, 'ea']]],
            ['name' => 'LED Light Bulb', 'category' => 'Household', 'featured' => true, 'photo' => 'home-led-bulb',
                'description' => 'Warm white 9 W LED, E27 screw base. Uses far less power than a halogen.', 'variants' => [['ANAS-LED-1', ['Pack' => 'Single'], 4.90, 1, 'ea'], ['ANAS-LED-4', ['Pack' => 'Pack of 4'], 15.90, 4, 'ea']]],
            ['name' => 'Notebooks', 'category' => 'Household', 'photo' => 'home-notebooks',
                'description' => 'Three hard-cover ruled notebooks in assorted colours and sizes.', 'variants' => $one('ANAS-NBK-3', 8.90, 3, 'ea')],
            ['name' => 'Kitchen Scissors', 'category' => 'Household', 'photo' => 'home-scissors',
                'description' => 'All-metal scissors for the kitchen, craft drawer or workshop.', 'variants' => $one('ANAS-SCI-EA', 8.50, 1, 'ea')],
            ['name' => 'Soy Wax Candle', 'category' => 'Household', 'photo' => 'home-candle',
                'description' => 'A clean-burning soy candle in a glass jar, about 40 hours burn time.', 'variants' => $one('ANAS-CND-SOY', 19.90, 1, 'ea')],
            ['name' => 'Insulated Water Bottle', 'category' => 'Household', 'photo' => 'home-water-bottle',
                'description' => 'Double-walled stainless steel. Keeps drinks cold for 24 hours, 750 mL.', 'variants' => $one('ANAS-WBT-750', 29.90, 1, 'ea')],
            ['name' => 'Alkaline Batteries', 'category' => 'Household', 'featured' => true, 'photo' => 'home-batteries',
                'description' => 'Long-lasting 1.5 V alkaline batteries for remotes, clocks, toys and torches.', 'variants' => [['ANAS-BAT-AA4', ['Type' => 'AA, pack of 4'], 4.90, 4, 'ea'], ['ANAS-BAT-A34', ['Type' => 'AAA, pack of 4'], 4.90, 4, 'ea'], ['ANAS-BAT-D2', ['Type' => 'D, pack of 2'], 6.90, 2, 'ea']]],
            ['name' => 'LED Torch', 'category' => 'Household', 'photo' => 'home-torch',
                'description' => 'Bright LED torch with a metal body. Takes two D batteries, sold separately.', 'variants' => $one('ANAS-TOR-1', 14.90, 1, 'ea')],
            ['name' => 'Safety Matches', 'category' => 'Household', 'photo' => 'home-matches',
                'description' => 'Wooden safety matches for stoves, candles and barbecues. Keep away from children.', 'variants' => $one('ANAS-MTC-5', 2.50, 5, 'ea')],
            ['name' => 'Ballpoint Pens', 'category' => 'Household', 'photo' => 'home-pens',
                'description' => 'Smooth-writing blue ink pens with coloured barrels. Pack of three.', 'variants' => $one('ANAS-PEN-3', 3.50, 3, 'ea')],
            ['name' => 'Rubber Thongs', 'category' => 'Household', 'photo' => 'home-thongs',
                'description' => 'Light rubber thongs for the house, garden and beach.', 'variants' => [['ANAS-THG-S', ['Size' => 'S (36-38)'], 6.90, 1, 'ea'], ['ANAS-THG-M', ['Size' => 'M (39-41)'], 6.90, 1, 'ea'], ['ANAS-THG-L', ['Size' => 'L (42-44)'], 6.90, 1, 'ea']]],
        ];
    }
}
