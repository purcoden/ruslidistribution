<?php

namespace Database\Seeders;

use App\Modules\Catalog\Models\Brand;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductCategory;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Catalog\Support\ProductSaver;
use App\Modules\Organization\Models\Company;
use App\Modules\Store\Models\StoreArticle;
use App\Modules\Store\Models\StoreTestimonial;
use App\Support\CompanyContext;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Demo range for the ANA Furniture online shop (FURNITURE_COMPANY, default FURN): about ten products in each of
 * Sofa, Chair, Table, Bed, Storage and Lighting, with colours or sizes, dimensions and real photos plus two close-ups each
 * for the gallery (database/seeders/furniture, from Unsplash under the Unsplash License; see the README there). A dozen
 * products go on sale for 30 days.
 *
 * Safe to run again: a product whose SKU already exists is not added twice, but its photos are replaced with the
 * current ones, so an earlier run picks up new pictures. It adds no stock or costs: add opening stock with
 * `php artisan stock:opening --company=FURN --cartons=10`. Prices and sizes are examples, change them before selling.
 *
 *   php artisan db:seed --class=AnaFurnitureCatalogSeeder
 */
class AnaFurnitureCatalogSeeder extends Seeder
{
    /** Demo products on sale, % off. */
    private const SALES = [
        'Chesterfield Sofa' => 20, 'Sky Blue Sofa' => 15, 'Mocha Sofa' => 25, 'Mustard Accent Chair' => 20, 'Swivel Lounge Chair' => 15,
        'Nordic Dining Chair' => 10, 'Walnut Dining Table' => 20, 'C-Shaped Side Table' => 30, 'Channel Velvet Bed' => 15,
        'Hotel Bed' => 20, 'Rattan Sideboard' => 25, 'Copper Pendant Cluster' => 30,
    ];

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
        $refreshed = 0;

        foreach ($this->products() as $row) {
            $skus = array_column($row['variants'], 0);
            $existing = ProductVariant::query()->where('company_id', $company->id)->whereIn('sku', $skus)->first()?->product;
            if ($existing) {
                $refreshed += $this->refreshPhotos($existing, $row['photo']) ? 1 : 0;
                $this->demoSale($existing);

                continue;
            }

            $category = ProductCategory::query()->where('company_id', $company->id)->whereNull('parent_id')->where('name', $row['category'])->first()
                ?? ProductCategory::query()->forceCreate(['company_id' => $company->id, 'name' => $row['category']]);
            [$width, $height, $depth] = $row['size'];
            $hasVariants = count($row['variants']) > 1;

            $saver->save($company, null, [
                'name' => $row['name'], 'description' => $row['description'], 'type' => 'stock',
                'category_id' => $category->id, 'brand_id' => $brand->id, 'tax_code_id' => $taxCode,
                'track_expiry' => false, 'has_variants' => $hasVariants,
                'web_visible' => true, 'featured' => $row['featured'],
                'units' => [['key' => 'u1', 'id' => null, 'name' => 'Each', 'factor' => 1]],
                'attributes' => [],
                'variants' => array_map(fn (array $v) => [
                    'id' => null, 'sku' => $v[0], 'options' => $v[1], 'price' => $v[2],
                    'width_cm' => $v[3][0] ?? $width, 'height_cm' => $v[3][1] ?? $height, 'length_cm' => $v[3][2] ?? $depth,
                    'weight_kg' => $row['weight'], 'barcodes' => [],
                ], $row['variants']),
            ], $this->photos($row['photo']), false);
            $added++;
            $this->demoSale(ProductVariant::query()->where('company_id', $company->id)->where('sku', $skus[0])->firstOrFail()->product);
        }

        $onSale = Product::query()->where('company_id', $company->id)->whereNotNull('sale_percent')->count();
        $this->command?->info("ANA Furniture catalogue: {$added} products added, photos updated on {$refreshed}, {$onSale} on sale, for {$company->name}.");
        $this->seedContent($company);
    }

    /**
     * Published guides for the Articles section, and hidden sample testimonials that show staff the format: only
     * publish testimonials with a real customer's words.
     */
    private function seedContent(Company $company): void
    {
        $articles = 0;
        foreach ($this->articles() as $i => $row) {
            $slug = StoreArticle::uniqueSlug($company->id, $row['title']);
            if (StoreArticle::query()->where('company_id', $company->id)->where('title', $row['title'])->exists()) {
                continue;
            }
            $article = new StoreArticle(['title' => $row['title'], 'slug' => $slug, 'category' => $row['category'], 'excerpt' => $row['excerpt'], 'body' => $row['body']]);
            $article->company_id = $company->id;
            $article->published_at = now()->subDays(3 + $i * 9);
            $cover = $this->upload($row['cover']);
            $article->cover_path = $cover?->store("store-content/{$company->id}", 'public');
            $article->save();
            $articles++;
        }

        $samples = 0;
        if (! StoreTestimonial::query()->where('company_id', $company->id)->exists()) {
            foreach ([
                ['Sample review', 'Replace with a real customer', 'Write the customer\'s own words here, then turn on “Show on the shop”.', 5],
                ['Sample review', 'Replace with a real customer', 'Ask happy customers if you may quote them, and how they\'d like to be named.', 5],
                ['Sample review', 'Replace with a real customer', 'Link the product they bought so shoppers can open it from the review.', 4],
            ] as $sort => [$name, $location, $quote, $rating]) {
                $testimonial = new StoreTestimonial(['name' => $name, 'location' => $location, 'quote' => $quote, 'rating' => $rating, 'published' => false, 'sort' => $sort]);
                $testimonial->company_id = $company->id;
                $testimonial->save();
                $samples++;
            }
        }

        $this->command?->info("Web content: {$articles} articles published, {$samples} hidden sample testimonials added.");
    }

    /**
     * @return list<array{title: string, category: string, excerpt: string, cover: string, body: string}>
     */
    private function articles(): array
    {
        return [
            [
                'title' => 'How to Choose the Right Sofa Size', 'category' => 'Buying guide', 'cover' => 'sofa-tan-leather',
                'excerpt' => 'Measure twice, buy once: a simple way to find a sofa that fits your room, your doorways and the way you sit.',
                'body' => "A sofa is the piece you use most, so it is worth ten minutes with a tape measure before you fall for one.\n\n## Measure the room\nMark the sofa's footprint on the floor with masking tape. Leave about 75 to 90 cm to walk past it, and 40 to 50 cm between the sofa and a coffee table so knees and cups both fit.\n\n## Measure the way in\nCheck the width of every door, hallway and turn on the way to the room. Compare them with the sofa's depth and height, not only its width: most sofas go through a door on their side.\n\n## Think about how you sit\n- Seat depth of 55 cm or more suits lounging and tucking your feet up.\n- A shallower seat and firmer cushions are easier for getting up and down.\n- Count the people who sit there every evening, not the number at Christmas.\n\nOur product pages list width, height and depth for every sofa. If you are unsure, send us your measurements and we will help you choose.",
            ],
            [
                'title' => 'Caring for Timber Furniture', 'category' => 'Care', 'cover' => 'table-walnut-dining',
                'excerpt' => 'A few easy habits keep timber tables, chairs and cabinets looking good for years.',
                'body' => "Timber is a natural material. It moves a little with the seasons and it rewards a bit of care.\n\n## Everyday cleaning\nDust with a soft, dry cloth. For marks, use a cloth just damp with water and a drop of mild soap, then dry straight away. Avoid sprays with silicone or ammonia.\n\n## Heat, water and sun\n- Use coasters and placemats for hot dishes and glasses.\n- Wipe up spills quickly so they do not leave rings.\n- Keep pieces out of strong direct sun, which fades and dries the finish.\n- Leave some space from heaters and air-conditioning vents.\n\n## Now and then\nOiled finishes like a fresh coat of the same oil once or twice a year. Lacquered finishes only need cleaning. Check screws and bolts on chairs and tables every few months and tighten them gently.",
            ],
            [
                'title' => 'Five Ways to Make a Small Living Room Feel Bigger', 'category' => 'Ideas', 'cover' => 'storage-floating-shelves',
                'excerpt' => 'Light colours, raised legs and storage on the wall: small changes that make a compact room feel open.',
                'body' => "You do not need more square metres to make a room feel roomier. These ideas work in apartments and small houses alike.\n\n## 1. Choose furniture on legs\nSofas, chairs and cabinets on slim legs show more floor, and the eye reads more floor as more space.\n\n## 2. Go up the wall\nFloating shelves and wall cabinets keep things off the floor. Hang them a little higher to draw the eye up.\n\n## 3. Keep a light palette\nLight walls and a pale rug bounce light around. Add colour with cushions and a throw that are easy to change.\n\n## 4. Pick pieces that do two jobs\nA coffee table with a shelf, a bed with storage underneath or nesting side tables earn their place.\n\n## 5. Leave clear paths\nKeep the walkway from the door to the window free. A room you can move through easily feels bigger.",
            ],
            [
                'title' => 'Choosing a Bed Frame and Mattress Size', 'category' => 'Buying guide', 'cover' => 'bed-sage',
                'excerpt' => 'Single, double, queen or king: what the standard Australian sizes are and how to choose between them.',
                'body' => "Bed frames are made to fit standard mattress sizes, so start with the mattress.\n\n## Standard Australian mattress sizes\n- Single: 92 × 188 cm\n- King single: 107 × 203 cm\n- Double: 138 × 188 cm\n- Queen: 153 × 203 cm\n- King: 183 × 203 cm\n\n## Which size suits you\nA queen suits most couples and fits most main bedrooms. Choose a king if you share with a restless sleeper or children who visit in the morning. A king single gives a growing teenager more length than a single.\n\n## Leave room around the bed\nAim for about 60 cm on each side and at the foot to make the bed and open drawers. Remember that the frame is larger than the mattress: our product pages list the frame's own width and length.",
            ],
        ];
    }

    private function upload(string $photo): ?UploadedFile
    {
        $path = database_path("seeders/furniture/{$photo}.jpg");
        if (! is_file($path)) {
            return null;
        }
        // Work on a copy: the saver moves the upload into storage.
        $copy = tempnam(sys_get_temp_dir(), 'anaf');
        copy($path, $copy);

        return new UploadedFile($copy, "{$photo}.jpg", 'image/jpeg', null, true);
    }

    /**
     * The product photo first, then its close-ups for the gallery.
     *
     * @return list<UploadedFile>
     */
    private function photos(string $photo): array
    {
        return array_values(array_filter([$this->upload($photo), $this->upload("gallery/{$photo}-2"), $this->upload("gallery/{$photo}-3")]));
    }

    private function refreshPhotos(Product $product, string $photo): bool
    {
        $files = $this->photos($photo);
        if (! $files) {
            return false;
        }

        return DB::transaction(function () use ($product, $files) {
            $product->photos()->get()->each->delete();
            $paths = [];
            foreach ($files as $i => $file) {
                $paths[] = $path = $file->store("products/{$product->company_id}", 'public');
                $product->photos()->create(['path' => $path, 'sort' => $i + 1]);
            }

            return collect($paths)->every(fn ($path) => Storage::disk('public')->exists($path));
        });
    }

    /**
     * A few demo products on sale for 30 days, so the promo page has something to show. A sale staff ended comes
     * back only if the seeder runs again.
     */
    private function demoSale(Product $product): void
    {
        $percent = self::SALES[$product->name] ?? null;
        if ($percent === null || $product->sale_percent !== null) {
            return;
        }
        $product->forceFill(['sale_percent' => $percent, 'sale_starts_on' => null, 'sale_ends_on' => today()->addDays(30)])->save();
    }

    /**
     * Each variant: [SKU, options, price, optional [width, height, depth] in cm].
     *
     * @return list<array<string, mixed>>
     */
    private function products(): array
    {
        $colours = fn (string $prefix, int|float $price, array $names) => array_map(
            fn (string $name) => ["{$prefix}-".strtoupper(substr(str_replace(' ', '', $name), 0, 3)), ['Colour' => $name], $price],
            $names,
        );
        $one = fn (string $sku, int|float $price) => [[$sku, [], $price]];

        return [
            // Sofa
            ['name' => 'Modern Sofa', 'category' => 'Sofa', 'featured' => true, 'size' => [210, 85, 90], 'weight' => 48, 'photo' => 'sofa-green-velvet',
                'description' => "A deep three-seater in soft velvet with solid timber legs.\nFixed back cushions keep their shape.",
                'variants' => [['ANAF-SOF-GRN', ['Colour' => 'Green'], 499], ['ANAF-SOF-BEI', ['Colour' => 'Beige'], 499], ['ANAF-SOF-GRY', ['Colour' => 'Grey'], 499]]],
            ['name' => 'Chesterfield Sofa', 'category' => 'Sofa', 'featured' => false, 'size' => [214, 86, 92], 'weight' => 55, 'photo' => 'sofa-grey-chesterfield',
                'description' => 'Button-tufted back and rolled arms in a hard-wearing woven fabric.', 'variants' => $colours('ANAF-CHE', 749, ['Grey', 'Navy'])],
            ['name' => 'Tan Leather Sofa', 'category' => 'Sofa', 'featured' => true, 'size' => [220, 84, 95], 'weight' => 62, 'photo' => 'sofa-tan-leather',
                'description' => 'Full-grain leather that softens with age, on angled timber legs.', 'variants' => $one('ANAF-TLS-TAN', 1299)],
            ['name' => 'Rust Two-Seater', 'category' => 'Sofa', 'featured' => false, 'size' => [168, 82, 88], 'weight' => 38, 'photo' => 'sofa-rust',
                'description' => 'A compact two-seater for apartments and studies, with a sprung seat.', 'variants' => $colours('ANAF-RTS', 599, ['Rust', 'Olive'])],
            ['name' => 'Sky Blue Sofa', 'category' => 'Sofa', 'featured' => false, 'size' => [190, 84, 88], 'weight' => 42, 'photo' => 'sofa-sky-blue',
                'description' => 'Tufted seat cushions and slim arms in a light blue weave.', 'variants' => $one('ANAF-SBS-BLU', 649)],
            ['name' => 'Cream Leather Sofa', 'category' => 'Sofa', 'featured' => false, 'size' => [205, 88, 96], 'weight' => 58, 'photo' => 'sofa-cream-leather',
                'description' => 'Plump pillow arms and a deep seat in cream leather.', 'variants' => $one('ANAF-CLS-CRM', 899)],
            ['name' => 'Sunny Sofa', 'category' => 'Sofa', 'featured' => false, 'size' => [198, 73, 88], 'weight' => 36, 'photo' => 'sofa-yellow',
                'description' => 'Box-shaped and bright, with removable, washable covers.', 'variants' => $colours('ANAF-SUN', 549, ['Yellow', 'Grey'])],
            ['name' => 'Caramel Leather Lounge', 'category' => 'Sofa', 'featured' => false, 'size' => [230, 80, 95], 'weight' => 64, 'photo' => 'sofa-caramel-leather',
                'description' => 'Biscuit-tufted caramel leather on a solid timber plinth.', 'variants' => $one('ANAF-CLL-CAR', 1099)],
            ['name' => 'Mocha Sofa', 'category' => 'Sofa', 'featured' => false, 'size' => [215, 78, 98], 'weight' => 50, 'photo' => 'sofa-mocha',
                'description' => 'Low and relaxed, in a suede-look fabric that resists marks.', 'variants' => $one('ANAF-MOC-BRN', 699)],
            ['name' => 'Charcoal Corner Sofa', 'category' => 'Sofa', 'featured' => false, 'size' => [260, 84, 170], 'weight' => 85, 'photo' => 'sofa-charcoal-corner',
                'description' => 'An L-shaped corner sofa with a chaise you can set on either side.', 'variants' => $one('ANAF-CCS-CHA', 1399)],

            // Chair
            ['name' => 'Modern Armchair', 'category' => 'Chair', 'featured' => true, 'size' => [78, 80, 75], 'weight' => 17, 'photo' => 'chair-grey-armchair',
                'description' => 'A perfect blend of comfort and style. High quality fabric with solid wood legs that fits any modern interior.',
                'variants' => [['ANAF-ARM-GRY', ['Colour' => 'Grey'], 299], ['ANAF-ARM-GRN', ['Colour' => 'Green'], 299], ['ANAF-ARM-BEI', ['Colour' => 'Beige'], 299], ['ANAF-ARM-BRN', ['Colour' => 'Brown'], 299]]],
            ['name' => 'Dining Chair', 'category' => 'Chair', 'featured' => true, 'size' => [45, 88, 50], 'weight' => 5, 'photo' => 'chair-farmhouse-dining',
                'description' => 'A solid timber ladder-back dining chair with turned legs.', 'variants' => [['ANAF-DCH-WAL', [], 129]]],
            ['name' => 'Mustard Accent Chair', 'category' => 'Chair', 'featured' => false, 'size' => [72, 86, 78], 'weight' => 14, 'photo' => 'chair-mustard-accent',
                'description' => 'A high-back accent chair that brightens a reading corner.', 'variants' => $colours('ANAF-MAC', 349, ['Mustard', 'Green'])],
            ['name' => 'Cloud Lounge Chair', 'category' => 'Chair', 'featured' => false, 'size' => [80, 75, 78], 'weight' => 12, 'photo' => 'chair-shell-lounge',
                'description' => 'A curved bentwood shell with a padded seat.', 'variants' => [['ANAF-LCH-CRM', [], 429]]],
            ['name' => 'Tufted Vanity Chair', 'category' => 'Chair', 'featured' => false, 'size' => [55, 78, 52], 'weight' => 7, 'photo' => 'chair-tufted-vanity',
                'description' => 'A button-tufted chair for a dressing table or bedroom.', 'variants' => $one('ANAF-TVC-WHT', 189)],
            ['name' => 'Nordic Dining Chair', 'category' => 'Chair', 'featured' => false, 'size' => [48, 82, 52], 'weight' => 5, 'photo' => 'chair-nordic-dining',
                'description' => 'A moulded seat with a padded cushion on beech legs.', 'variants' => $colours('ANAF-NDC', 89, ['Black', 'White'])],
            ['name' => 'Upholstered Dining Chair', 'category' => 'Chair', 'featured' => false, 'size' => [50, 92, 56], 'weight' => 7, 'photo' => 'chair-upholstered-dining',
                'description' => 'A wing-back dining chair in soft grey fabric on oak legs.', 'variants' => $one('ANAF-UDC-GRY', 159)],
            ['name' => 'Blush Armchair', 'category' => 'Chair', 'featured' => false, 'size' => [66, 80, 70], 'weight' => 11, 'photo' => 'chair-blush-armchair',
                'description' => 'A tufted armchair in blush pink on tapered legs.', 'variants' => $one('ANAF-BLA-PNK', 279)],
            ['name' => 'Swivel Lounge Chair', 'category' => 'Chair', 'featured' => false, 'size' => [70, 88, 72], 'weight' => 13, 'photo' => 'chair-swivel-lounge',
                'description' => 'A full-turn swivel chair on a four-star oak base.', 'variants' => $one('ANAF-SLC-TAU', 389)],
            ['name' => 'Mustard Slipper Chair', 'category' => 'Chair', 'featured' => false, 'size' => [62, 84, 74], 'weight' => 10, 'photo' => 'chair-mustard-slipper',
                'description' => 'An armless tufted chair that fits small spaces.', 'variants' => $one('ANAF-MSC-MUS', 259)],
            ['name' => 'Leather Sling Armchair', 'category' => 'Chair', 'featured' => false, 'size' => [68, 76, 80], 'weight' => 12, 'photo' => 'chair-leather-sling',
                'description' => 'A steel frame with a leather sling seat and timber arms.', 'variants' => $one('ANAF-LSA-BRN', 459)],
            ['name' => 'Timber Bar Stool', 'category' => 'Chair', 'featured' => false, 'size' => [40, 75, 40], 'weight' => 4, 'photo' => 'chair-timber-bar-stool',
                'description' => 'A light timber stool for kitchen benches.', 'variants' => $one('ANAF-TBS-NAT', 79)],
            ['name' => 'Black Bar Stool', 'category' => 'Chair', 'featured' => false, 'size' => [46, 102, 46], 'weight' => 5, 'photo' => 'chair-black-bar-stool',
                'description' => 'A moulded seat on beech legs with a steel footrest.', 'variants' => $one('ANAF-BBS-BLK', 95)],
            ['name' => 'Eames-Style Chair', 'category' => 'Chair', 'featured' => false, 'size' => [46, 81, 53], 'weight' => 4, 'photo' => 'chair-white-eames',
                'description' => 'A moulded chair on beech legs with steel cross bracing.', 'variants' => $one('ANAF-ESC-WHT', 79)],

            // Table
            ['name' => 'Wooden Coffee Table', 'category' => 'Table', 'featured' => true, 'size' => [80, 40, 80], 'weight' => 16, 'photo' => 'table-round-coffee',
                'description' => 'Round solid timber coffee tables, sold as a nesting pair.', 'variants' => [['ANAF-CTB-BRN', [], 199]]],
            ['name' => 'Round Dining Table', 'category' => 'Table', 'featured' => false, 'size' => [80, 74, 80], 'weight' => 14, 'photo' => 'table-round-dining',
                'description' => 'A white round table that seats two to four.', 'variants' => $one('ANAF-RDT-WHT', 249)],
            ['name' => 'Oak Dining Set', 'category' => 'Table', 'featured' => false, 'size' => [160, 75, 90], 'weight' => 60, 'photo' => 'table-oak-dining-set',
                'description' => 'An oval oak table with six matching chairs.', 'variants' => $one('ANAF-ODS-OAK', 1190)],
            ['name' => 'Walnut Dining Table', 'category' => 'Table', 'featured' => false, 'size' => [200, 76, 100], 'weight' => 55, 'photo' => 'table-walnut-dining',
                'description' => 'A solid walnut top on sled legs, seats six to eight.', 'variants' => [['ANAF-WDT-180', ['Size' => '180 cm'], 990, [180, 76, 95]], ['ANAF-WDT-200', ['Size' => '200 cm'], 1090, [200, 76, 100]]]],
            ['name' => 'Teak Dining Table', 'category' => 'Table', 'featured' => false, 'size' => [180, 76, 90], 'weight' => 50, 'photo' => 'table-teak-dining',
                'description' => 'A mid-century teak table with tapered legs.', 'variants' => $one('ANAF-TDT-TEA', 1350)],
            ['name' => 'Scandi Dining Table', 'category' => 'Table', 'featured' => false, 'size' => [140, 75, 80], 'weight' => 28, 'photo' => 'table-scandi-dining',
                'description' => 'A white top on beech legs that seats four.', 'variants' => $one('ANAF-SDT-WHT', 690)],
            ['name' => 'Round Bedside Table', 'category' => 'Table', 'featured' => false, 'size' => [40, 50, 40], 'weight' => 4, 'photo' => 'table-bedside-round',
                'description' => 'A small round table with dipped timber legs.', 'variants' => $one('ANAF-RBT-WHT', 89)],
            ['name' => 'C-Shaped Side Table', 'category' => 'Table', 'featured' => false, 'size' => [45, 60, 35], 'weight' => 6, 'photo' => 'table-c-side',
                'description' => 'Slides under a sofa to hold a laptop or a cup, with a shelf for magazines.', 'variants' => $one('ANAF-CST-WAL', 129)],
            ['name' => 'Console Table', 'category' => 'Table', 'featured' => false, 'size' => [120, 78, 35], 'weight' => 15, 'photo' => 'table-console',
                'description' => 'A slim hallway table with two drawers on hairpin legs.', 'variants' => $one('ANAF-CON-OAK', 349)],
            ['name' => 'Study Desk', 'category' => 'Table', 'featured' => false, 'size' => [120, 90, 55], 'weight' => 25, 'photo' => 'table-study-desk',
                'description' => 'A timber desk with a raised shelf and a cable slot.', 'variants' => $one('ANAF-STD-WAL', 459)],
            ['name' => 'Café Table', 'category' => 'Table', 'featured' => false, 'size' => [70, 74, 70], 'weight' => 10, 'photo' => 'table-cafe',
                'description' => 'A round table for a breakfast nook or balcony.', 'variants' => $one('ANAF-CAF-NAT', 219)],

            // Bed
            ['name' => 'Linen Bed Frame', 'category' => 'Bed', 'featured' => true, 'size' => [160, 110, 210], 'weight' => 55, 'photo' => 'bed-ivory',
                'description' => 'An upholstered bed frame with a panelled headboard and a slatted base. Mattress not included.',
                'variants' => [['ANAF-BED-QN', ['Size' => 'Queen'], 899, [160, 110, 210]], ['ANAF-BED-KG', ['Size' => 'King'], 1099, [190, 110, 210]]]],
            ['name' => 'Tufted Bed', 'category' => 'Bed', 'featured' => false, 'size' => [165, 130, 215], 'weight' => 60, 'photo' => 'bed-tufted',
                'description' => 'A tall tufted headboard in ivory velvet. Mattress not included.', 'variants' => [['ANAF-TFB-QN', ['Size' => 'Queen'], 1290], ['ANAF-TFB-KG', ['Size' => 'King'], 1490]]],
            ['name' => 'Navy Linen Bed', 'category' => 'Bed', 'featured' => false, 'size' => [160, 100, 210], 'weight' => 48, 'photo' => 'bed-navy-linen',
                'description' => 'A low-profile frame with a padded headboard. Mattress not included.', 'variants' => $one('ANAF-NLB-QN', 899)],
            ['name' => 'Platform Bed', 'category' => 'Bed', 'featured' => false, 'size' => [165, 95, 212], 'weight' => 52, 'photo' => 'bed-platform',
                'description' => 'A black platform base with a wide upholstered headboard. Mattress not included.', 'variants' => $one('ANAF-PLB-QN', 999)],
            ['name' => 'Channel Velvet Bed', 'category' => 'Bed', 'featured' => false, 'size' => [170, 125, 218], 'weight' => 65, 'photo' => 'bed-channel-velvet',
                'description' => 'Channel-quilted velvet on a deep surround. Mattress not included.', 'variants' => [['ANAF-CVB-QN', ['Size' => 'Queen'], 1590], ['ANAF-CVB-KG', ['Size' => 'King'], 1790]]],
            ['name' => 'White Linen Bed', 'category' => 'Bed', 'featured' => false, 'size' => [160, 105, 210], 'weight' => 46, 'photo' => 'bed-white-linen',
                'description' => 'A soft linen-look frame for calm, light rooms. Mattress not included.', 'variants' => $one('ANAF-WLB-QN', 849)],
            ['name' => 'Timber Platform Bed', 'category' => 'Bed', 'featured' => false, 'size' => [170, 30, 215], 'weight' => 58, 'photo' => 'bed-timber-platform',
                'description' => 'A low recycled-timber base with no headboard. Mattress not included.', 'variants' => $one('ANAF-TPB-QN', 790)],
            ['name' => 'Sage Bed', 'category' => 'Bed', 'featured' => false, 'size' => [160, 100, 210], 'weight' => 47, 'photo' => 'bed-sage',
                'description' => 'A timber frame with a soft headboard. Mattress not included.', 'variants' => $one('ANAF-SGB-QN', 949)],
            ['name' => 'Hotel Bed', 'category' => 'Bed', 'featured' => false, 'size' => [190, 120, 215], 'weight' => 62, 'photo' => 'bed-hotel',
                'description' => 'A king bed with a padded headboard, like a good hotel room. Mattress not included.', 'variants' => $one('ANAF-HTB-KG', 1190)],
            ['name' => 'Panel Headboard Bed', 'category' => 'Bed', 'featured' => false, 'size' => [165, 140, 212], 'weight' => 57, 'photo' => 'bed-panel-headboard',
                'description' => 'A tall grey headboard with horizontal panels. Mattress not included.', 'variants' => $one('ANAF-PHB-QN', 1050)],
            ['name' => 'Storage Bed', 'category' => 'Bed', 'featured' => false, 'size' => [165, 105, 212], 'weight' => 70, 'photo' => 'bed-black-storage',
                'description' => 'Gas-lift base with room for linen and suitcases. Mattress not included.', 'variants' => $one('ANAF-STB-QN', 1290)],

            // Storage
            ['name' => 'Bedside Cabinet', 'category' => 'Storage', 'featured' => false, 'size' => [50, 60, 35], 'weight' => 9, 'photo' => 'storage-bedside-cabinet',
                'description' => 'A rounded timber cabinet with two open shelves.', 'variants' => $one('ANAF-BSC-NAT', 189)],
            ['name' => 'Floating Shelves', 'category' => 'Storage', 'featured' => true, 'size' => [180, 120, 25], 'weight' => 20, 'photo' => 'storage-floating-shelves',
                'description' => 'A set of wall cubes and a low media shelf, fixings included.', 'variants' => $one('ANAF-FLS-OAK', 299)],
            ['name' => 'Tall Wall Cabinet', 'category' => 'Storage', 'featured' => false, 'size' => [50, 160, 30], 'weight' => 22, 'photo' => 'storage-wall-cabinet',
                'description' => 'A wall-hung cabinet with open cubbies and a door.', 'variants' => $one('ANAF-TWC-OAK', 389)],
            ['name' => 'White Sideboard', 'category' => 'Storage', 'featured' => false, 'size' => [180, 75, 45], 'weight' => 40, 'photo' => 'storage-white-sideboard',
                'description' => 'Four push-to-open doors with a timber top.', 'variants' => $one('ANAF-WSB-WHT', 549)],
            ['name' => 'Oak Bookcase', 'category' => 'Storage', 'featured' => false, 'size' => [200, 220, 35], 'weight' => 75, 'photo' => 'storage-oak-bookcase',
                'description' => 'A floor-to-ceiling grid of shelves for a home library.', 'variants' => $one('ANAF-OBC-OAK', 699)],
            ['name' => 'Green Chest of Drawers', 'category' => 'Storage', 'featured' => false, 'size' => [90, 80, 45], 'weight' => 32, 'photo' => 'storage-green-drawers',
                'description' => 'Five drawers in a deep green lacquer.', 'variants' => $one('ANAF-GCD-GRN', 429)],
            ['name' => 'White Chest of Drawers', 'category' => 'Storage', 'featured' => false, 'size' => [80, 95, 45], 'weight' => 30, 'photo' => 'storage-white-drawers',
                'description' => 'Six drawers with round handles.', 'variants' => $one('ANAF-WCD-WHT', 399)],
            ['name' => 'Rattan Sideboard', 'category' => 'Storage', 'featured' => false, 'size' => [160, 70, 42], 'weight' => 36, 'photo' => 'storage-rattan-sideboard',
                'description' => 'Rattan cane doors on a timber frame.', 'variants' => $one('ANAF-RSB-NAT', 799)],
            ['name' => 'Floating Vanity Unit', 'category' => 'Storage', 'featured' => false, 'size' => [100, 45, 46], 'weight' => 28, 'photo' => 'storage-vanity-unit',
                'description' => 'A wall-hung unit with a drawer and an open shelf.', 'variants' => $one('ANAF-FVU-OAK', 459)],
            ['name' => 'Mustard Sideboard', 'category' => 'Storage', 'featured' => false, 'size' => [150, 70, 40], 'weight' => 34, 'photo' => 'storage-mustard-sideboard',
                'description' => 'A low sideboard with ribbed doors in mustard.', 'variants' => $one('ANAF-MSB-MUS', 599)],

            // Lighting
            ['name' => 'Studio Floor Lamp', 'category' => 'Lighting', 'featured' => true, 'size' => [30, 150, 40], 'weight' => 5, 'photo' => 'light-floor-lamp',
                'description' => 'An adjustable steel floor lamp with a dome shade. Globe not included.', 'variants' => $colours('ANAF-SFL', 149, ['Charcoal', 'White'])],
            ['name' => 'Dome Pendant Light', 'category' => 'Lighting', 'featured' => false, 'size' => [38, 30, 38], 'weight' => 2, 'photo' => 'light-pendant',
                'description' => 'A matt dome pendant for kitchens and dining. Globe not included.', 'variants' => $one('ANAF-DPL-WHT', 89)],
            ['name' => 'Glow Desk Lamp', 'category' => 'Lighting', 'featured' => false, 'size' => [18, 45, 18], 'weight' => 1.5, 'photo' => 'light-desk-lamp',
                'description' => 'A small lamp with a tilting shade and a round base.', 'variants' => $one('ANAF-GDL-WHT', 79)],
            ['name' => 'Copper Pendant Cluster', 'category' => 'Lighting', 'featured' => false, 'size' => [60, 120, 60], 'weight' => 6, 'photo' => 'light-copper-cluster',
                'description' => 'Five copper domes on adjustable cords. Globes not included.', 'variants' => $one('ANAF-CPC-COP', 349)],
            ['name' => 'Wire Pendant Pair', 'category' => 'Lighting', 'featured' => false, 'size' => [30, 35, 30], 'weight' => 2, 'photo' => 'light-wire-pendants',
                'description' => 'Two black wire cage pendants for an island bench. Globes not included.', 'variants' => $one('ANAF-WPP-BLK', 159)],
            ['name' => 'Tripod Reading Lamp', 'category' => 'Lighting', 'featured' => false, 'size' => [45, 160, 45], 'weight' => 4, 'photo' => 'light-tripod-floor',
                'description' => 'A tall reading lamp with an arched arm. Globe not included.', 'variants' => $one('ANAF-TRL-BLK', 189)],
        ];
    }
}
