<?php

namespace Database\Seeders;

use App\Modules\Catalog\Models\Brand;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductCategory;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Catalog\Support\ProductSaver;
use App\Modules\Organization\Models\Company;
use App\Support\CompanyContext;
use Database\Seeders\Concerns\SeedsShopCatalog;
use Illuminate\Database\Seeder;

/**
 * Demo range for the ANA Shop online shop (ANA_SHOP_COMPANY, default SHOP): about 70 groceries and household items
 * in nine categories, with net content for unit pricing, origin and allergens, and real photos plus two close-ups each
 * (database/seeders/grocery, from Unsplash under the Unsplash License; see the README there). A dozen go on sale for
 * 30 days. Basic foods use the GST-free tax code; snacks, drinks, ice cream and household items carry GST.
 *
 * Safe to run again: a product whose SKU already exists is not added twice, but its photos are replaced. It adds no
 * stock: add opening stock with `php artisan stock:opening --company=SHOP --cartons=20`. Prices, origins and
 * ingredients are examples: check them against your own stock and labels before selling.
 *
 *   php artisan db:seed --class=AnaShopCatalogSeeder
 */
class AnaShopCatalogSeeder extends Seeder
{
    use SeedsShopCatalog;

    /** Demo products on sale, % off. */
    private const SALES = [
        'Strawberries' => 25, 'Blueberries' => 20, 'Hass Avocado' => 30, 'Truss Tomatoes' => 15, 'Greek Yoghurt' => 20,
        'Free Range Eggs' => 10, 'Seeded Sourdough' => 15, 'Chicken Breast Fillets' => 20, 'Extra Virgin Olive Oil' => 25,
        'Coffee Beans' => 20, 'Frozen Mixed Berries' => 15, 'Handmade Lavender Soap' => 30,
    ];

    /** Categories whose items carry GST; the rest are GST-free basic food. */
    private const TAXABLE = ['Snacks & Drinks', 'Household'];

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
                $refreshed += $this->refreshPhotos($existing, $row['photo']) ? 1 : 0;
                $this->demoSale($existing, self::SALES);

                continue;
            }

            $category = ProductCategory::query()->where('company_id', $company->id)->whereNull('parent_id')->where('name', $row['category'])->first()
                ?? ProductCategory::query()->forceCreate(['company_id' => $company->id, 'name' => $row['category']]);
            $taxable = $row['gst'] ?? in_array($row['category'], self::TAXABLE, true);

            $saver->save($company, null, [
                'name' => $row['name'], 'description' => $row['description'], 'type' => 'stock',
                'category_id' => $category->id, 'brand_id' => $brand->id, 'tax_code_id' => $taxable ? $gst : $free,
                'track_expiry' => $row['category'] !== 'Household', 'has_variants' => count($row['variants']) > 1,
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

        $onSale = Product::query()->where('company_id', $company->id)->whereNotNull('sale_percent')->count();
        $this->command?->info("ANA Shop catalogue: {$added} products added, photos updated on {$refreshed}, {$onSale} on sale, for {$company->name}.");
        $this->seedContent($company, $this->articles());
    }

    /**
     * @return list<array{title: string, category: string, excerpt: string, cover: string, body: string}>
     */
    private function articles(): array
    {
        return [
            [
                'title' => 'How to Store Fruit and Vegetables So They Last', 'category' => 'Tips', 'cover' => 'veg-spinach',
                'excerpt' => 'Some produce likes the fridge, some hates it. A quick guide to less waste and fresher food.',
                'body' => "Storing produce in the right place can add days to its life.\n\n## Into the fridge\nLeafy greens, berries, broccoli, carrots, capsicums and cucumbers keep best in the crisper. Keep greens in a container lined with a paper towel to soak up moisture.\n\n## On the bench\n- Tomatoes taste better kept out of the fridge until they are ripe.\n- Bananas, mangoes and avocados ripen on the bench; move ripe avocados to the fridge to slow them down.\n- Potatoes and onions like a cool, dark, dry cupboard, stored apart from each other.\n\n## Keep apart\nApples, bananas and avocados give off ethylene, which speeds up ripening. Keep them away from leafy greens unless you want something to ripen faster.\n\n## Wash just before eating\nWashing before storing adds moisture that leads to mould. Rinse produce just before you use it.",
            ],
            [
                'title' => 'A Simple Weekly Pantry Checklist', 'category' => 'Guide', 'cover' => 'pantry-rigatoni',
                'excerpt' => 'Keep these staples on hand and a quick dinner is never far away.',
                'body' => "A well-stocked pantry saves trips to the shop and makes weeknight cooking easier.\n\n## The basics\n- Rice and pasta\n- Plain flour\n- Olive oil\n- Tinned tomatoes and beans\n- Stock\n- Salt, pepper and a few favourite spices\n\n## For breakfast\nOats or muesli, honey, tea and coffee cover most mornings.\n\n## Check before you shop\nLook at best-before dates and move older items to the front. Write a list from what is running low, and shop the list.\n\n## Store well\nKeep opened flour, rice and nuts in airtight containers in a cool, dry spot. Nuts last longer in the fridge.",
            ],
            [
                'title' => 'Five Quick Breakfasts for Busy Mornings', 'category' => 'Recipes', 'cover' => 'dairy-yoghurt-cups',
                'excerpt' => 'Ready in ten minutes or less, with ingredients you can pick up in one shop.',
                'body' => "Breakfast does not need to take long.\n\n## 1. Yoghurt and berries\nGreek yoghurt with a handful of berries and a drizzle of honey.\n\n## 2. Avocado toast\nSmashed avocado on toasted sourdough with lemon, salt and pepper.\n\n## 3. Muesli with milk\nToasted muesli with cold milk and sliced banana.\n\n## 4. Scrambled eggs\nTwo eggs scrambled in a little butter, with spinach stirred through at the end.\n\n## 5. Overnight oats\nMix oats, milk and yoghurt in a jar before bed, then top with fruit in the morning.",
            ],
            [
                'title' => 'Getting the Most from Fresh Bread', 'category' => 'Tips', 'cover' => 'bakery-white-sourdough',
                'excerpt' => 'Why sourdough keeps longer, where to store a loaf, and how to bring stale bread back.',
                'body' => "Fresh bread is best in the first two days, but a few habits stretch it further.\n\n## Store it right\nKeep loaves cut side down on a board, or in a paper or cloth bag. Plastic keeps bread soft but can make the crust chewy and lead to mould.\n\n## Not in the fridge\nThe fridge makes bread go stale faster. If you won't finish a loaf in two or three days, slice it and freeze it.\n\n## From the freezer\nToast slices straight from frozen, or thaw at room temperature in about half an hour.\n\n## Revive a stale loaf\nRun it briefly under the tap, then warm it in a hot oven for five to ten minutes. Leftover bread also makes great croutons and breadcrumbs.",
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
            // Fruit
            ['name' => 'Pink Lady Apples', 'category' => 'Fruit', 'featured' => true, 'photo' => 'fruit-pink-lady-apple', 'origin' => $au,
                'description' => 'Crisp and sweet with a little tang. Great for lunchboxes and baking.', 'variants' => $one('ANAS-APL-PL1', 5.90, 1, 'kg')],
            ['name' => 'Royal Gala Apples', 'category' => 'Fruit', 'photo' => 'fruit-red-apples', 'origin' => $au,
                'description' => 'Mild, sweet and juicy, with thin skin.', 'variants' => $one('ANAS-APL-RG1', 4.90, 1, 'kg')],
            ['name' => 'Bananas', 'category' => 'Fruit', 'featured' => true, 'photo' => 'fruit-bananas', 'origin' => $au,
                'description' => 'Cavendish bananas, ripened ready to eat in a day or two.', 'variants' => $one('ANAS-BAN-CAV', 3.90, 1, 'kg')],
            ['name' => 'Navel Oranges', 'category' => 'Fruit', 'photo' => 'fruit-navel-oranges', 'origin' => $au,
                'description' => 'Seedless and easy to peel, for eating and juicing.', 'variants' => $one('ANAS-ORA-NAV', 4.50, 1, 'kg')],
            ['name' => 'Valencia Oranges', 'category' => 'Fruit', 'photo' => 'fruit-valencia-oranges', 'origin' => $au,
                'description' => 'The juicing orange: thin skin and plenty of juice.', 'variants' => [['ANAS-ORA-V1', ['Size' => '1 kg'], 3.90, 1, 'kg'], ['ANAS-ORA-V3', ['Size' => '3 kg bag'], 9.90, 3, 'kg']]],
            ['name' => 'Mandarins', 'category' => 'Fruit', 'photo' => 'fruit-mandarin', 'origin' => $au,
                'description' => 'Imperial mandarins: sweet, juicy and easy to peel.', 'variants' => $one('ANAS-MAN-IMP', 5.50, 1, 'kg')],
            ['name' => 'Strawberries', 'category' => 'Fruit', 'featured' => true, 'photo' => 'fruit-strawberries', 'origin' => $au,
                'description' => 'Sweet, ripe strawberries. Keep in the fridge and rinse just before eating.', 'variants' => $one('ANAS-STR-250', 4.50, 250, 'g')],
            ['name' => 'Blueberries', 'category' => 'Fruit', 'photo' => 'fruit-blueberries', 'origin' => $au,
                'description' => 'Plump blueberries for breakfast bowls, baking or snacking.', 'variants' => $one('ANAS-BLU-125', 4.00, 125, 'g')],
            ['name' => 'Seedless Watermelon', 'category' => 'Fruit', 'photo' => 'fruit-watermelon', 'origin' => $au,
                'description' => 'Crisp, sweet and refreshing. Sold as a half melon, about 3 kg.', 'variants' => $one('ANAS-WAT-HLF', 6.90, 1, 'ea')],
            ['name' => 'Hass Avocado', 'category' => 'Fruit', 'featured' => true, 'photo' => 'fruit-avocado', 'origin' => $au,
                'description' => 'Creamy Hass avocados. Ripe when the skin darkens and gives a little to gentle pressure.', 'variants' => [['ANAS-AVO-1', ['Pack' => 'Each'], 1.90, 1, 'ea'], ['ANAS-AVO-4', ['Pack' => 'Bag of 4'], 6.50, 4, 'ea']]],
            ['name' => 'Mango', 'category' => 'Fruit', 'photo' => 'fruit-mango', 'origin' => $au,
                'description' => 'Sweet, golden-fleshed mangoes.', 'variants' => $one('ANAS-MAN-KP', 2.50, 1, 'ea')],
            ['name' => 'Lemons', 'category' => 'Fruit', 'photo' => 'fruit-lemons', 'origin' => $au,
                'description' => 'Juicy lemons for cooking, dressings and drinks.', 'variants' => $one('ANAS-LEM-500', 3.50, 500, 'g')],
            ['name' => 'Pineapple', 'category' => 'Fruit', 'photo' => 'fruit-pineapple', 'origin' => $au,
                'description' => 'Sweet tropical pineapple. Ripe when it smells sweet at the base.', 'variants' => $one('ANAS-PIN-EA', 4.90, 1, 'ea')],
            ['name' => 'Packham Pears', 'category' => 'Fruit', 'photo' => 'fruit-pear', 'origin' => $au,
                'description' => 'Smooth, juicy pears that soften as they ripen.', 'variants' => $one('ANAS-PEA-PAC', 4.90, 1, 'kg')],

            // Vegetables
            ['name' => 'Washed Potatoes', 'category' => 'Vegetables', 'featured' => true, 'photo' => 'veg-potatoes', 'origin' => $au,
                'description' => 'All-rounder potatoes for mashing, roasting and chips.', 'variants' => [['ANAS-POT-2', ['Size' => '2 kg'], 4.50, 2, 'kg'], ['ANAS-POT-4', ['Size' => '4 kg'], 7.90, 4, 'kg']]],
            ['name' => 'Truss Tomatoes', 'category' => 'Vegetables', 'photo' => 'veg-tomatoes', 'origin' => $au,
                'description' => 'Ripened on the vine for full flavour. Store out of the fridge.', 'variants' => $one('ANAS-TOM-TRU', 4.50, 500, 'g')],
            ['name' => 'Carrots', 'category' => 'Vegetables', 'photo' => 'veg-carrots', 'origin' => $au,
                'description' => 'Sweet, crunchy carrots for snacking, salads and roasting.', 'variants' => $one('ANAS-CAR-1K', 2.50, 1, 'kg')],
            ['name' => 'Broccoli', 'category' => 'Vegetables', 'photo' => 'veg-broccoli', 'origin' => $au,
                'description' => 'Fresh green broccoli heads, about 350 g each.', 'variants' => $one('ANAS-BRO-EA', 2.90, 1, 'ea')],
            ['name' => 'Baby Spinach', 'category' => 'Vegetables', 'photo' => 'veg-spinach', 'origin' => $au,
                'description' => 'Tender baby spinach leaves, washed and ready to eat.', 'variants' => $one('ANAS-SPI-120', 3.50, 120, 'g')],
            ['name' => 'Brown Onions', 'category' => 'Vegetables', 'photo' => 'veg-onions', 'origin' => $au,
                'description' => 'The everyday cooking onion. Store somewhere cool and dark.', 'variants' => $one('ANAS-ONI-1K', 2.90, 1, 'kg')],
            ['name' => 'Lebanese Cucumbers', 'category' => 'Vegetables', 'photo' => 'veg-cucumbers', 'origin' => $au,
                'description' => 'Small, crisp cucumbers with thin skin.', 'variants' => $one('ANAS-CUC-500', 3.90, 500, 'g')],
            ['name' => 'Mixed Capsicums', 'category' => 'Vegetables', 'photo' => 'veg-capsicums', 'origin' => $au,
                'description' => 'Red, yellow, orange and green capsicums.', 'variants' => $one('ANAS-CAP-MIX', 5.50, 4, 'ea')],
            ['name' => 'Cos Lettuce', 'category' => 'Vegetables', 'photo' => 'veg-lettuce', 'origin' => $au,
                'description' => 'Crunchy leaves for salads, wraps and burgers.', 'variants' => $one('ANAS-LET-COS', 2.50, 1, 'ea')],
            ['name' => 'Curly Kale', 'category' => 'Vegetables', 'photo' => 'veg-kale', 'origin' => $au,
                'description' => 'Hearty greens for salads, soups and smoothies.', 'variants' => $one('ANAS-KAL-BUN', 3.90, 1, 'ea')],

            // Dairy & Eggs
            ['name' => 'Full Cream Milk', 'category' => 'Dairy & Eggs', 'featured' => true, 'photo' => 'dairy-milk', 'origin' => $au, 'ingredients' => 'Milk.', 'allergens' => 'Contains milk.',
                'description' => 'Fresh, creamy full cream milk. Keep refrigerated.', 'variants' => [['ANAS-MLK-1L', ['Size' => '1 L'], 1.90, 1, 'l'], ['ANAS-MLK-2L', ['Size' => '2 L'], 3.50, 2, 'l'], ['ANAS-MLK-3L', ['Size' => '3 L'], 4.90, 3, 'l']]],
            ['name' => 'Free Range Eggs', 'category' => 'Dairy & Eggs', 'featured' => true, 'photo' => 'dairy-eggs-bowl', 'origin' => $au, 'allergens' => 'Contains egg.',
                'description' => 'Large free range eggs, 700 g per dozen.', 'variants' => [['ANAS-EGG-6', ['Pack' => '6 eggs'], 4.20, 6, 'ea'], ['ANAS-EGG-12', ['Pack' => '12 eggs'], 7.50, 12, 'ea']]],
            ['name' => 'Cage Free Eggs Tray', 'category' => 'Dairy & Eggs', 'photo' => 'dairy-eggs-tray', 'origin' => $au, 'allergens' => 'Contains egg.',
                'description' => 'A tray of 30 cage free eggs for big families and bakers.', 'variants' => $one('ANAS-EGG-30', 14.90, 30, 'ea')],
            ['name' => 'Aged Gouda', 'category' => 'Dairy & Eggs', 'photo' => 'dairy-cheese-wheel', 'origin' => 'Product of the Netherlands', 'ingredients' => 'Milk, salt, cultures, rennet.', 'allergens' => 'Contains milk.',
                'description' => 'Nutty, caramel-sweet gouda aged for 12 months.', 'variants' => $one('ANAS-GOU-200', 8.50, 200, 'g')],
            ['name' => 'Creamy Blue Cheese', 'category' => 'Dairy & Eggs', 'photo' => 'dairy-blue-cheese', 'origin' => 'Product of France', 'ingredients' => 'Milk, salt, cultures, rennet, Penicillium roqueforti.', 'allergens' => 'Contains milk.',
                'description' => 'Rich, tangy blue cheese. Lovely with figs, pears and walnuts.', 'variants' => $one('ANAS-BLC-150', 7.90, 150, 'g')],
            ['name' => 'Salted Butter', 'category' => 'Dairy & Eggs', 'photo' => 'dairy-butter', 'origin' => $au, 'ingredients' => 'Cream (milk), salt.', 'allergens' => 'Contains milk.',
                'description' => 'Churned from fresh cream, for spreading and baking.', 'variants' => $one('ANAS-BUT-250', 4.90, 250, 'g')],
            ['name' => 'Greek Yoghurt', 'category' => 'Dairy & Eggs', 'photo' => 'dairy-greek-yoghurt', 'origin' => $au, 'ingredients' => 'Milk, milk solids, live cultures.', 'allergens' => 'Contains milk.',
                'description' => 'Thick, creamy natural yoghurt with no added sugar.', 'variants' => [['ANAS-YOG-500', ['Size' => '500 g'], 4.50, 500, 'g'], ['ANAS-YOG-1K', ['Size' => '1 kg'], 7.90, 1, 'kg']]],
            ['name' => 'Strawberry Yoghurt Cups', 'category' => 'Dairy & Eggs', 'photo' => 'dairy-yoghurt-cups', 'origin' => $au, 'ingredients' => 'Milk, strawberries (12%), sugar, milk solids, live cultures.', 'allergens' => 'Contains milk.',
                'description' => 'Creamy yoghurt layered with real strawberries. Four cups of 150 g.', 'variants' => $one('ANAS-YOC-4', 5.90, 600, 'g')],

            // Bakery
            ['name' => 'Seeded Sourdough', 'category' => 'Bakery', 'featured' => true, 'photo' => 'bakery-seeded-sourdough', 'ingredients' => 'Wheat flour, water, seeds (sunflower, linseed, sesame), rye flour, salt.', 'allergens' => 'Contains gluten (wheat, rye) and sesame.',
                'description' => 'Slow-fermented sourdough packed with seeds. Baked fresh each morning.', 'variants' => $one('ANAS-SDS-800', 7.50, 800, 'g')],
            ['name' => 'Sliced Rye Bread', 'category' => 'Bakery', 'photo' => 'bakery-rye-loaf', 'ingredients' => 'Rye flour, wheat flour, water, salt, yeast.', 'allergens' => 'Contains gluten (wheat, rye).',
                'description' => 'A dense, tangy rye loaf, sliced for toast and sandwiches.', 'variants' => $one('ANAS-RYE-700', 6.50, 700, 'g')],
            ['name' => 'White Sourdough', 'category' => 'Bakery', 'photo' => 'bakery-white-sourdough', 'ingredients' => 'Wheat flour, water, salt.', 'allergens' => 'Contains gluten (wheat).',
                'description' => 'A classic crusty sourdough with an open, chewy crumb.', 'variants' => $one('ANAS-SDW-800', 6.90, 800, 'g')],
            ['name' => 'Choc Chip Cookies', 'category' => 'Bakery', 'photo' => 'bakery-choc-chip-cookies', 'gst' => true, 'ingredients' => 'Wheat flour, butter, sugar, chocolate chips (20%), eggs, vanilla, salt.', 'allergens' => 'Contains gluten (wheat), milk, egg and soy.',
                'description' => 'Chewy cookies baked in store. Six in a pack.', 'variants' => $one('ANAS-CCC-6', 5.50, 6, 'ea')],
            ['name' => 'Double Choc Chunk Cookies', 'category' => 'Bakery', 'photo' => 'bakery-choc-chunk-cookies', 'gst' => true, 'ingredients' => 'Wheat flour, butter, dark chocolate (25%), brown sugar, eggs, cocoa, salt.', 'allergens' => 'Contains gluten (wheat), milk, egg and soy.',
                'description' => 'Big, gooey cookies with chunks of dark chocolate. Four in a pack.', 'variants' => $one('ANAS-DCC-4', 6.50, 4, 'ea')],

            // Meat & Seafood
            ['name' => 'Whole Chicken', 'category' => 'Meat & Seafood', 'photo' => 'meat-whole-chicken', 'origin' => $au,
                'description' => 'A fresh free range chicken, about 1.6 kg. Roast with lemon and herbs.', 'variants' => $one('ANAS-CHK-WHL', 13.90, 1.6, 'kg')],
            ['name' => 'Chicken Breast Fillets', 'category' => 'Meat & Seafood', 'featured' => true, 'photo' => 'meat-chicken-breast', 'origin' => $au,
                'description' => 'Skinless chicken breast fillets, trimmed and ready to cook.', 'variants' => [['ANAS-CHB-500', ['Size' => '500 g'], 7.50, 500, 'g'], ['ANAS-CHB-1K', ['Size' => '1 kg'], 13.90, 1, 'kg']]],
            ['name' => 'Scotch Fillet Steaks', 'category' => 'Meat & Seafood', 'photo' => 'meat-scotch-fillet', 'origin' => $au,
                'description' => 'Two well-marbled grass fed scotch fillet steaks, about 400 g.', 'variants' => $one('ANAS-SCF-2', 19.90, 400, 'g')],
            ['name' => 'Atlantic Salmon Portions', 'category' => 'Meat & Seafood', 'photo' => 'meat-salmon', 'origin' => 'Product of Australia (Tasmania)', 'allergens' => 'Contains fish.',
                'description' => 'Two skin-on salmon portions, about 250 g. Serving suggestion shown.', 'variants' => $one('ANAS-SAL-2', 11.90, 250, 'g')],
            ['name' => 'BBQ Meat Pack', 'category' => 'Meat & Seafood', 'photo' => 'meat-bbq-pack', 'origin' => $au,
                'description' => 'Beef sausages, lamb chops and rump steak for the barbecue, about 1.5 kg.', 'variants' => $one('ANAS-BBQ-PK', 29.90, 1.5, 'kg')],

            // Pantry
            ['name' => 'Basmati Rice', 'category' => 'Pantry', 'featured' => true, 'photo' => 'pantry-basmati-rice', 'origin' => 'Product of India', 'ingredients' => 'Basmati rice.',
                'description' => 'Long-grain aged basmati that cooks up light and fluffy.', 'variants' => [['ANAS-RIC-1K', ['Size' => '1 kg'], 4.50, 1, 'kg'], ['ANAS-RIC-5K', ['Size' => '5 kg'], 17.90, 5, 'kg']]],
            ['name' => 'Rigatoni', 'category' => 'Pantry', 'photo' => 'pantry-rigatoni', 'origin' => 'Product of Italy', 'ingredients' => 'Durum wheat semolina, water.', 'allergens' => 'Contains gluten (wheat).',
                'description' => 'Bronze-cut rigatoni that holds rich sauces.', 'variants' => $one('ANAS-RIG-500', 2.90, 500, 'g')],
            ['name' => 'Extra Virgin Olive Oil', 'category' => 'Pantry', 'photo' => 'pantry-olive-oil', 'origin' => $au, 'ingredients' => 'Extra virgin olive oil.',
                'description' => 'Cold-pressed, fruity and peppery. For dressings and cooking.', 'variants' => [['ANAS-OIL-500', ['Size' => '500 mL'], 9.90, 500, 'ml'], ['ANAS-OIL-1L', ['Size' => '1 L'], 17.90, 1, 'l']]],
            ['name' => 'Whole Spice Selection', 'category' => 'Pantry', 'photo' => 'pantry-spices', 'origin' => 'Packed in Australia from imported ingredients',
                'ingredients' => 'Cumin seeds, coriander seeds, black peppercorns, cinnamon quills, cloves, cardamom, dried chillies.',
                'description' => 'Seven whole spices in reusable jars, to toast and grind as you cook.', 'variants' => $one('ANAS-SPC-SET', 19.90, 7, 'ea')],
            ['name' => 'Plain Flour', 'category' => 'Pantry', 'photo' => 'pantry-flour', 'origin' => $au, 'ingredients' => 'Wheat flour.', 'allergens' => 'Contains gluten (wheat).',
                'description' => 'All-purpose flour for cakes, sauces and pastry.', 'variants' => $one('ANAS-FLR-2K', 3.50, 2, 'kg')],
            ['name' => 'Raw Honey', 'category' => 'Pantry', 'photo' => 'pantry-honey', 'origin' => $au, 'ingredients' => 'Honey.',
                'description' => 'Unheated, unfiltered honey from local beekeepers.', 'variants' => $one('ANAS-HON-500', 11.90, 500, 'g')],
            ['name' => 'Toasted Muesli', 'category' => 'Pantry', 'photo' => 'pantry-muesli', 'ingredients' => 'Rolled oats, almonds, coconut, honey, sunflower oil, pepitas, sultanas.', 'allergens' => 'Contains gluten (oats), tree nuts. May contain sesame.',
                'description' => 'Crunchy oat clusters with nuts and seeds, lightly sweetened with honey.', 'variants' => $one('ANAS-MUE-750', 6.90, 750, 'g')],
            ['name' => 'Egg Noodles', 'category' => 'Pantry', 'photo' => 'pantry-egg-noodles', 'ingredients' => 'Wheat flour, egg (8%), salt.', 'allergens' => 'Contains gluten (wheat) and egg.',
                'description' => 'Thin egg noodles for stir-fries and soups. Ready in four minutes.', 'variants' => $one('ANAS-NOD-400', 2.90, 400, 'g')],
            ['name' => 'Coffee Beans', 'category' => 'Pantry', 'featured' => true, 'photo' => 'pantry-coffee-beans', 'gst' => false, 'ingredients' => '100% arabica coffee beans.',
                'description' => 'A medium roast with chocolate and caramel notes. Roasted in small batches.', 'variants' => [['ANAS-COF-250', ['Size' => '250 g'], 12.90, 250, 'g'], ['ANAS-COF-1K', ['Size' => '1 kg'], 39.90, 1, 'kg']]],
            ['name' => 'English Breakfast Tea', 'category' => 'Pantry', 'photo' => 'pantry-tea', 'ingredients' => 'Black tea.',
                'description' => 'A strong, malty loose-leaf tea. Good with milk.', 'variants' => $one('ANAS-TEA-EB', 6.50, 200, 'g')],

            // Snacks & Drinks
            ['name' => 'Natural Almonds', 'category' => 'Snacks & Drinks', 'photo' => 'snack-almonds', 'origin' => $au, 'ingredients' => 'Almonds.', 'allergens' => 'Contains tree nuts.',
                'description' => 'Raw Australian almonds. Store in the fridge to keep them fresh.', 'variants' => $one('ANAS-ALM-500', 12.90, 500, 'g')],
            ['name' => 'Sea Salt Potato Chips', 'category' => 'Snacks & Drinks', 'featured' => true, 'photo' => 'snack-chips', 'ingredients' => 'Potatoes, sunflower oil, sea salt.',
                'description' => 'Thick-cut kettle chips with a crunch.', 'variants' => $one('ANAS-CHP-150', 3.50, 150, 'g')],
            ['name' => 'Assorted Chocolates', 'category' => 'Snacks & Drinks', 'photo' => 'snack-chocolates', 'ingredients' => 'Milk chocolate, dark chocolate, cream, sugar, hazelnuts, butter.', 'allergens' => 'Contains milk, tree nuts and soy.',
                'description' => 'A box of milk and dark truffles and pralines.', 'variants' => $one('ANAS-CHO-200', 14.90, 200, 'g')],
            ['name' => 'Fresh Orange Juice', 'category' => 'Snacks & Drinks', 'photo' => 'drink-orange-juice', 'gst' => false, 'origin' => $au, 'ingredients' => 'Orange juice.',
                'description' => 'Squeezed from Australian oranges with nothing added. Keep refrigerated.', 'variants' => [['ANAS-OJ-1L', ['Size' => '1 L'], 4.50, 1, 'l'], ['ANAS-OJ-2L', ['Size' => '2 L'], 7.90, 2, 'l']]],
            ['name' => 'Sparkling Lemonade', 'category' => 'Snacks & Drinks', 'photo' => 'drink-lemonade', 'ingredients' => 'Sparkling water, cane sugar, lemon juice (10%), lime juice, natural mint flavour.',
                'description' => 'Lightly sweetened with real lemon and lime. Four 330 mL bottles.', 'variants' => $one('ANAS-LEM-4PK', 6.90, 1320, 'ml')],
            ['name' => 'Lemon Iced Tea', 'category' => 'Snacks & Drinks', 'photo' => 'drink-iced-tea', 'ingredients' => 'Water, black tea, cane sugar, lemon juice, lime juice.',
                'description' => 'Brewed black tea with lemon and lime. Serve over ice.', 'variants' => $one('ANAS-ICT-1L', 3.90, 1, 'l')],
            ['name' => 'Spring Water', 'category' => 'Snacks & Drinks', 'photo' => 'drink-spring-water', 'gst' => false, 'origin' => $au, 'ingredients' => 'Spring water.',
                'description' => 'Still Australian spring water.', 'variants' => [['ANAS-WAT-1', ['Pack' => '600 mL bottle'], 1.50, 600, 'ml'], ['ANAS-WAT-24', ['Pack' => '24 × 600 mL'], 15.90, 14.4, 'l']]],

            // Frozen
            ['name' => 'Mango Ice Cream', 'category' => 'Frozen', 'photo' => 'frozen-mango-ice-cream', 'gst' => true, 'ingredients' => 'Cream (milk), milk, sugar, mango purée (18%), egg yolk.', 'allergens' => 'Contains milk and egg.',
                'description' => 'Creamy ice cream made with real mango.', 'variants' => $one('ANAS-ICM-1L', 8.90, 1, 'l')],
            ['name' => 'Strawberry Ice Cream Cones', 'category' => 'Frozen', 'photo' => 'frozen-ice-cream-cones', 'gst' => true, 'ingredients' => 'Milk, cream, sugar, wafer cone (wheat flour, sugar), strawberries (8%).', 'allergens' => 'Contains milk, gluten (wheat) and soy.',
                'description' => 'Strawberry ice cream in crisp wafer cones. Four in a box.', 'variants' => $one('ANAS-ICC-4', 7.50, 4, 'ea')],
            ['name' => 'Frozen Mixed Berries', 'category' => 'Frozen', 'photo' => 'frozen-berries', 'origin' => 'Packed in Australia from imported ingredients', 'ingredients' => 'Raspberries, blueberries, blackberries.',
                'description' => 'Snap-frozen berries for smoothies, baking and breakfast.', 'variants' => $one('ANAS-FMB-1K', 11.90, 1, 'kg')],
            ['name' => 'Garden Vegetable Pizza', 'category' => 'Frozen', 'photo' => 'frozen-veg-pizza', 'gst' => true, 'ingredients' => 'Wheat flour, tomato, mozzarella (milk), tomatoes, olives, basil, olive oil, salt, yeast.', 'allergens' => 'Contains gluten (wheat) and milk.',
                'description' => 'Thin, crisp base with tomato, mozzarella, olives and basil. Bake from frozen in 12 minutes.', 'variants' => $one('ANAS-PIZ-VEG', 7.90, 400, 'g')],

            // Household
            ['name' => 'Refillable Cleaner Bottles', 'category' => 'Household', 'photo' => 'home-cleaner-bottles',
                'description' => 'Two amber glass spray bottles labelled for kitchen and bathroom. Fill with your own cleaner.', 'variants' => $one('ANAS-HCB-2', 14.90, 2, 'ea')],
            ['name' => 'Toilet Paper', 'category' => 'Household', 'featured' => true, 'photo' => 'home-toilet-paper',
                'description' => 'Soft 3-ply toilet paper made from recycled paper.', 'variants' => [['ANAS-TP-12', ['Pack' => '12 rolls'], 8.90, 12, 'ea'], ['ANAS-TP-24', ['Pack' => '24 rolls'], 15.90, 24, 'ea']]],
            ['name' => 'Handmade Lavender Soap', 'category' => 'Household', 'photo' => 'home-lavender-soap', 'ingredients' => 'Olive oil, coconut oil, shea butter, lavender essential oil.',
                'description' => 'Gentle cold-process soap bars scented with lavender. Three bars.', 'variants' => $one('ANAS-SOP-LAV', 12.90, 3, 'ea')],
            ['name' => 'Olive Oil Soap Bar', 'category' => 'Household', 'photo' => 'home-olive-soap', 'ingredients' => 'Olive oil, water, sodium hydroxide, green clay.',
                'description' => 'A mild, unscented soap for sensitive skin.', 'variants' => $one('ANAS-SOP-OLV', 5.50, 1, 'ea')],
            ['name' => 'Charcoal & Clay Soap Trio', 'category' => 'Household', 'photo' => 'home-soap-stack', 'ingredients' => 'Coconut oil, olive oil, activated charcoal, kaolin clay, essential oils.',
                'description' => 'Charcoal, white clay and pink clay soaps in one pack.', 'variants' => $one('ANAS-SOP-TRI', 13.90, 3, 'ea')],
            ['name' => 'Soy Wax Candle', 'category' => 'Household', 'photo' => 'home-candle',
                'description' => 'A clean-burning soy candle in a glass jar, about 40 hours burn time.', 'variants' => $one('ANAS-CND-SOY', 19.90, 1, 'ea')],
            ['name' => 'Insulated Water Bottle', 'category' => 'Household', 'photo' => 'home-water-bottle',
                'description' => 'Double-walled stainless steel. Keeps drinks cold for 24 hours, 750 mL.', 'variants' => $one('ANAS-WBT-750', 29.90, 1, 'ea')],
            ['name' => 'Laundry Basket', 'category' => 'Household', 'photo' => 'home-laundry-basket',
                'description' => 'A sturdy 50 L plastic basket with handles.', 'variants' => $one('ANAS-LBK-50', 12.90, 1, 'ea')],
            ['name' => 'Spray Bottle', 'category' => 'Household', 'photo' => 'home-spray-cleaner',
                'description' => 'A 500 mL trigger spray bottle for cleaners or plants.', 'variants' => $one('ANAS-SPR-500', 3.90, 1, 'ea')],
        ];
    }
}
