<?php

namespace Tests\Feature\Catalog;

use App\Modules\Activity\Models\ActivityLog;
use App\Modules\Catalog\Models\Brand;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductCategory;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Sales\Models\PriceLevel;
use App\Support\Enums\ActivityEvent;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class ProductTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
        Storage::fake('public');
    }

    private function admin(): static
    {
        return $this->actingAs($this->userWith(['SHOP' => Role::Administrator, 'FOOD' => Role::Administrator]));
    }

    private function gst(string $company = 'SHOP'): int
    {
        return $this->company($company)->taxCodes()->where('code', 'GST')->value('id');
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_replace([
            'name' => 'Basmati rice 5 kg',
            'type' => 'stock',
            'supplier_name' => 'Sunrise Wholesale',
            'tax_code_id' => $this->gst(),
            'track_expiry' => '1',
            'has_variants' => '0',
            'units' => [['key' => 'u1', 'name' => 'Bag', 'factor' => '1'], ['key' => 'u2', 'name' => 'Carton', 'factor' => '4']],
            'variants' => [['price' => '18.50', 'initial_cost' => '11.2', 'barcodes' => ['u1' => '9300000000011', 'u2' => '']]],
        ], $overrides);
    }

    public function test_admin_adds_a_simple_product_with_an_automatic_sku(): void
    {
        $this->admin();

        $this->get(route('products.create'))->assertOk()->assertSee('Add product');
        $response = $this->post(route('products.store'), $this->payload())->assertSessionHasNoErrors();

        $product = Product::query()->firstOrFail();
        $response->assertRedirect(route('products.show', $product));
        $this->assertSame($this->company('SHOP')->id, $product->company_id);
        $this->assertTrue($product->track_expiry);
        $this->assertSame(['Bag' => 1, 'Carton' => 4], $product->units->pluck('factor', 'name')->all());

        $variant = $product->variants()->with('barcodes')->sole();
        $this->assertSame('SHOP-'.str_pad((string) $product->id, 5, '0', STR_PAD_LEFT), $variant->sku);
        $this->assertSame('18.50', $variant->price);
        $this->assertSame('11.2000', $variant->initial_cost);
        $this->assertSame(['9300000000011'], $variant->barcodes->pluck('code')->all());

        $log = ActivityLog::query()->where('event', ActivityEvent::ProductCreated)->sole();
        $this->assertStringContainsString('Basmati rice 5 kg', $log->description);

        $this->get(route('products.show', $product))->assertOk()->assertSee($variant->sku)->assertSee('$18.50')->assertSee('9300000000011');
    }

    public function test_a_stock_item_without_a_barcode_gets_an_internal_one(): void
    {
        $this->admin();
        $this->post(route('products.store'), $this->payload(['variants' => [['sku' => 'RICE-5', 'price' => '18.5', 'barcodes' => []]]]))->assertSessionHasNoErrors();

        $barcode = ProductVariant::query()->where('sku', 'RICE-5')->sole()->barcodes()->sole();
        $this->assertTrue($barcode->internal);
        $this->assertMatchesRegularExpression('/^29\d{11}$/', $barcode->code);

        // Saving again keeps the same internal code.
        $product = Product::query()->sole();
        $this->put(route('products.update', $product), $this->payload([
            'units' => [['key' => 'u'.$product->units[0]->id, 'id' => $product->units[0]->id, 'name' => 'Bag', 'factor' => '1']],
            'variants' => [['id' => $product->variants[0]->id, 'sku' => 'RICE-5', 'price' => '19', 'barcodes' => []]],
        ]))->assertSessionHasNoErrors();
        $this->assertSame($barcode->code, ProductVariant::query()->where('sku', 'RICE-5')->sole()->barcodes()->sole()->code);
    }

    public function test_variants_are_created_from_options(): void
    {
        $this->actingAs($this->userWith(['FURN' => Role::Administrator]));
        $tax = $this->company('FURN')->taxCodes()->where('code', 'GST')->value('id');

        $this->post(route('products.store'), [
            'name' => 'Oak chair', 'supplier_name' => 'Sunrise Wholesale', 'type' => 'stock', 'tax_code_id' => $tax, 'has_variants' => '1',
            'units' => [['key' => 'u1', 'name' => 'Pcs', 'factor' => '1']],
            'attributes' => [['name' => 'Colour', 'values' => ['Natural', 'Black']]],
            'variants' => [
                ['options' => ['Colour' => 'Natural'], 'price' => '149', 'barcodes' => []],
                ['options' => ['Colour' => 'Black'], 'price' => '159', 'sku' => 'CHAIR-BLK', 'barcodes' => []],
            ],
        ])->assertSessionHasNoErrors();

        $product = Product::query()->with('variants')->sole();
        $this->assertTrue($product->has_variants);
        $this->assertFalse($product->track_expiry);
        $this->assertSame([['Colour' => 'Natural'], ['Colour' => 'Black']], $product->variants->pluck('options')->all());
        $this->assertSame('FURN-'.str_pad((string) $product->id, 5, '0', STR_PAD_LEFT).'-1', $product->variants[0]->sku);
        $this->assertSame('CHAIR-BLK', $product->variants[1]->sku);
    }

    /** @return array<string, array{string, string, string}> */
    public static function shops(): array
    {
        return ['ANA Food' => ['FOOD', 'store', 'Flavour'], 'ANA Furniture' => ['FURN', 'furniture', 'Colour'], 'ANA Shop' => ['SHOP', 'grocery', 'Size']];
    }

    #[DataProvider('shops')]
    public function test_every_shop_adds_a_variable_product_with_its_supplier(string $code, string $routes, string $option): void
    {
        $company = $this->company($code);
        $this->actingAs($this->userWith([$code => Role::Administrator]))->post(route('company.switch'), ['company_id' => $company->id]);
        $this->get(route('products.create'))->assertOk()->assertSee('Variable product')->assertSee('Supplier')->assertSee('+ New supplier')
            ->assertSee('Net content')->assertSee('Weight with packaging');

        $this->post(route('products.store'), $this->payload([
            'name' => 'Variable item', 'tax_code_id' => $this->gst($code), 'has_variants' => '1', 'web_visible' => '1',
            'attributes' => [['name' => $option, 'values' => ['One', 'Two']]],
            'variants' => [['options' => [$option => 'One'], 'price' => '10', 'content_quantity' => '500', 'content_unit' => 'g', 'weight_kg' => '0.55'], ['options' => [$option => 'Two'], 'price' => '12']],
        ]))->assertSessionHasNoErrors();

        $product = Product::query()->where('company_id', $company->id)->with(['supplier', 'variants'])->sole();
        $this->assertSame(['Sunrise Wholesale', $company->id], [$product->supplier->name, $product->supplier->company_id]);
        $this->assertCount(2, $product->variants);
        $this->assertSame(['0.550', '500 g', null], [$product->variants[0]->weight_kg, $product->variants[0]->contentLabel(), $product->variants[1]->weight_kg]);

        PriceLevel::query()->forceCreate(['company_id' => $company->id, 'name' => 'Trade', 'discount_percent' => 10, 'sort' => 1, 'active' => true]);
        $this->get(route('products.show', $product))->assertOk()->assertSee("{$option}: Two")->assertSee('Prices by level');
        $this->get(route('products.edit', $product))->assertOk();

        // The shop gets both as options of one product, and never who supplies it.
        $catalog = $this->getJson(route("{$routes}.api.catalog"))->assertOk()->assertJsonCount(2, 'products')
            ->assertJsonPath('products.0.productId', (string) $product->id)->assertJsonPath('products.1.productId', (string) $product->id)
            ->assertJsonPath("products.1.options.{$option}", 'Two')->assertJsonPath('products.0.productName', 'Variable item');
        $this->assertStringNotContainsString('Sunrise', $catalog->getContent());
    }

    public function test_new_stock_items_need_a_supplier(): void
    {
        $this->admin();
        $shop = $this->company('SHOP');
        $this->post(route('products.store'), $this->payload(['supplier_name' => '']))->assertSessionHasErrors('supplier_id');
        $this->post(route('products.store'), $this->payload(['name' => 'Delivery', 'type' => 'service', 'supplier_name' => '', 'variants' => [['price' => '5']]]))->assertSessionHasNoErrors();

        // A new name adds the supplier once, whatever its capitals.
        $this->post(route('products.store'), $this->payload())->assertSessionHasNoErrors();
        $this->post(route('products.store'), $this->payload(['name' => 'Second', 'supplier_name' => ' sunrise WHOLESALE ', 'variants' => [['price' => '5']]]))->assertSessionHasNoErrors();
        $supplier = Supplier::query()->sole();
        $this->assertSame([$shop->id, 'Sunrise Wholesale', 'S0001'], [$supplier->company_id, $supplier->name, $supplier->code]);
        $this->assertSame(2, Product::query()->where('supplier_id', $supplier->id)->count());
        $this->assertSame(1, ActivityLog::query()->where('event', ActivityEvent::SupplierCreated)->count());

        // Only this company's active suppliers.
        $food = Supplier::namedOrNew($this->company('FOOD')->id, 'Food only');
        $this->post(route('products.store'), $this->payload(['name' => 'Third', 'supplier_name' => '', 'supplier_id' => $food->id, 'variants' => [['price' => '5']]]))->assertSessionHasErrors('supplier_id');
        Supplier::namedOrNew($shop->id, 'Closed Co')->update(['active' => false]);
        $this->post(route('products.store'), $this->payload(['name' => 'Third', 'supplier_name' => 'closed co', 'variants' => [['price' => '5']]]))->assertSessionHasErrors('supplier_name');
    }

    public function test_the_supplier_shows_in_the_list_and_can_be_changed(): void
    {
        $this->admin();
        $this->post(route('products.store'), $this->payload())->assertSessionHasNoErrors();
        $product = Product::query()->with(['variants', 'units'])->sole();
        $other = Supplier::namedOrNew($product->company_id, 'Harbour Imports');
        $save = fn (array $more) => $this->put(route('products.update', $product), $this->payload([
            'units' => $product->units->map(fn ($u) => ['key' => 'u'.$u->id, 'id' => $u->id, 'name' => $u->name, 'factor' => $u->factor])->all(),
            'variants' => [['id' => $product->variants[0]->id, 'price' => '18.50', 'initial_cost' => '11.2']],
        ] + $more));

        $save(['supplier_name' => '', 'supplier_id' => ''])->assertSessionHasErrors('supplier_id');
        $save(['supplier_name' => '', 'supplier_id' => $other->id])->assertSessionHasNoErrors();
        $this->assertSame($other->id, $product->fresh()->supplier_id);
        $this->assertStringContainsString('supplier', ActivityLog::query()->where('event', ActivityEvent::ProductUpdated)->sole()->description);

        $this->get(route('products.show', $product))->assertOk()->assertSee('Harbour Imports');
        $this->get(route('products.index', ['supplier' => $other->id]))->assertOk()->assertSee($product->name);
        $this->get(route('products.index', ['supplier' => Supplier::named($product->company_id, 'Sunrise Wholesale')->id]))->assertOk()->assertDontSee($product->name);
        $this->get(route('suppliers.show', $other))->assertOk()->assertSee('1 product');

        // From before suppliers were kept: can still be saved without one.
        $product->update(['supplier_id' => null]);
        $save(['supplier_name' => '', 'supplier_id' => ''])->assertSessionHasNoErrors();

        // Someone who may not see suppliers isn't asked, isn't shown any, and changes nothing.
        $product->update(['supplier_id' => $other->id]);
        $this->customRole('SHOP', 'Catalogue', ['products.view', 'products.update']);
        $this->actingAs($this->userWith(['SHOP' => 'custom_catalogue']));
        $this->get(route('products.edit', $product))->assertOk()->assertDontSee('Harbour Imports');
        $this->get(route('products.index'))->assertOk()->assertDontSee('Harbour Imports');
        $save(['supplier_name' => 'Sneaky', 'supplier_id' => ''])->assertSessionHasNoErrors();
        $this->assertSame($other->id, $product->fresh()->supplier_id);
    }

    public function test_variant_options_must_match_the_attributes_and_be_unique(): void
    {
        $this->admin();

        $this->post(route('products.store'), $this->payload([
            'has_variants' => '1',
            'attributes' => [['name' => 'Size', 'values' => ['1 kg', '5 kg']]],
            'variants' => [
                ['options' => ['Size' => '1 kg'], 'price' => '5'],
                ['options' => ['Size' => '1 kg'], 'price' => '6'],
                ['options' => ['Size' => '10 kg'], 'price' => '7'],
            ],
        ]))->assertSessionHasErrors();

        $this->assertSame(0, Product::query()->count());
    }

    public function test_sku_and_barcode_are_unique_per_company_only(): void
    {
        $this->admin();
        $this->post(route('products.store'), $this->payload(['variants' => [['sku' => 'RICE', 'price' => '1', 'barcodes' => ['u1' => '9300000000011']]]]))->assertSessionHasNoErrors();

        $this->post(route('products.store'), $this->payload(['name' => 'Other', 'variants' => [['sku' => 'rice', 'price' => '1', 'barcodes' => ['u1' => '9300000000011']]]]))
            ->assertSessionHasErrors();
        $this->assertSame(1, Product::query()->count());

        // The same SKU and factory barcode in another company is fine.
        $this->post(route('company.switch'), ['company_id' => $this->company('FOOD')->id]);
        $this->post(route('products.store'), $this->payload(['tax_code_id' => $this->gst('FOOD'), 'variants' => [['sku' => 'RICE', 'price' => '1', 'barcodes' => ['u1' => '9300000000011']]]]))
            ->assertSessionHasNoErrors();
        $this->assertSame(2, Product::query()->count());
    }

    public function test_units_need_a_base_unit_first(): void
    {
        $this->admin();

        $this->post(route('products.store'), $this->payload(['units' => [['key' => 'u1', 'name' => 'Carton', 'factor' => '12']]]))
            ->assertSessionHasErrors();
        $this->post(route('products.store'), $this->payload(['units' => [['key' => 'u1', 'name' => 'Pcs', 'factor' => '1'], ['key' => 'u2', 'name' => 'pcs', 'factor' => '6']]]))
            ->assertSessionHasErrors();
    }

    public function test_costs_are_hidden_and_kept_without_the_permission(): void
    {
        $this->admin();
        $this->post(route('products.store'), $this->payload(['variants' => [['sku' => 'RICE', 'price' => '18.5', 'initial_cost' => '11.25']]]));
        $product = Product::query()->with(['units', 'variants'])->sole();

        $this->customRole('SHOP', 'Catalogue', ['products.view', 'products.update']);
        $this->actingAs($this->userWith(['SHOP' => 'custom_catalogue']));

        $this->get(route('products.show', $product))->assertOk()->assertDontSee('$11.25')->assertDontSee('Average cost');
        $this->get(route('products.edit', $product))->assertOk()->assertDontSee('Starting cost');

        $this->put(route('products.update', $product), $this->payload([
            'units' => $product->units->map(fn ($u) => ['key' => 'u'.$u->id, 'id' => $u->id, 'name' => $u->name, 'factor' => $u->factor])->all(),
            'variants' => [['id' => $product->variants[0]->id, 'sku' => 'RICE', 'price' => '19', 'initial_cost' => '0.01']],
        ]))->assertSessionHasNoErrors();

        $variant = $product->variants[0]->refresh();
        $this->assertSame('19.00', $variant->price);
        $this->assertSame('11.2500', $variant->initial_cost);
    }

    public function test_photos_are_stored_and_removed(): void
    {
        $this->admin();
        $this->post(route('products.store'), $this->payload(['photos' => [UploadedFile::fake()->image('a.jpg', 800, 800), UploadedFile::fake()->image('b.png', 400, 400)]]))
            ->assertSessionHasNoErrors();

        $product = Product::query()->with(['photos', 'units', 'variants'])->sole();
        $this->assertCount(2, $product->photos);
        $first = $product->photos[0];
        Storage::disk('public')->assertExists($first->path);
        // A path, so it loads on any host name, and served by the app when public/storage isn't linked.
        $this->assertSame('/storage/'.$first->path, config('filesystems.disks.public.url').'/'.$first->path);
        $this->get('/storage/'.$first->path)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get('/storage/products/none.jpg')->assertNotFound();
        $this->put('/storage/evil.txt')->assertForbidden();

        $this->put(route('products.update', $product), $this->payload([
            'units' => $product->units->map(fn ($u) => ['key' => 'u'.$u->id, 'id' => $u->id, 'name' => $u->name, 'factor' => $u->factor])->all(),
            'variants' => [['id' => $product->variants[0]->id, 'sku' => $product->variants[0]->sku, 'price' => '18.5']],
            'remove_photos' => [$first->id],
        ]))->assertSessionHasNoErrors();

        $this->assertSame(1, $product->photos()->count());
        Storage::disk('public')->assertMissing($first->path);
    }

    /**
     * @param  list<array<string, mixed>>  $variants
     * @return array<string, mixed>
     */
    private function colours(array $variants, array $over = []): array
    {
        return $this->payload(['name' => 'Velvet chair', 'has_variants' => '1', 'web_visible' => '1', 'attributes' => [['name' => 'Colour', 'values' => ['Oak', 'Walnut', 'Black']]], 'variants' => $variants] + $over);
    }

    public function test_each_variant_has_its_own_photo_and_price_in_the_shop(): void
    {
        $this->admin();
        $photo = fn (string $name) => UploadedFile::fake()->image($name, 600, 600);
        $this->post(route('products.store'), $this->colours([
            ['options' => ['Colour' => 'Oak'], 'price' => '10', 'photo' => 'new:1'],
            ['options' => ['Colour' => 'Walnut'], 'price' => '12.50', 'photo' => 'new:2'],
            ['options' => ['Colour' => 'Black'], 'price' => '15', 'photo' => ''],
        ], ['photos' => [$photo('main.jpg'), $photo('oak.jpg'), $photo('walnut.jpg')]]))->assertSessionHasNoErrors();

        $product = Product::query()->with(['photos', 'variants', 'units'])->sole();
        [$main, $oak, $walnut] = $product->photos->all();
        $this->assertSame([$oak->id, $walnut->id, null], $product->variants->pluck('photo_id')->all());

        // Its own photo first, never another colour's. Without one, the photos of the product itself.
        $items = collect($this->getJson(route('grocery.api.catalog'))->assertOk()->json('products'))->keyBy(fn ($i) => $i['options']['Colour']);
        $this->assertSame([$oak->url(), $main->url()], $items['Oak']['images']);
        $this->assertSame([$walnut->url(), $main->url()], $items['Walnut']['images']);
        $this->assertSame([$main->url()], $items['Black']['images']);
        $this->assertSame([$oak->url(), $walnut->url(), $main->url()], [$items['Oak']['image'], $items['Walnut']['image'], $items['Black']['image']]);
        $this->assertSame([$main->url()], $items->pluck('cover')->unique()->values()->all());
        $this->assertEquals([10, 12.5, 15], $items->pluck('pricePerPack')->values()->all());

        $this->get(route('products.show', $product))->assertOk()->assertSee($oak->url());
        $this->get(route('products.edit', $product))->assertOk();

        // Two colours can share a photo; removing a photo takes it off its variants.
        $units = ['units' => $product->units->map(fn ($u) => ['key' => 'u'.$u->id, 'id' => $u->id, 'name' => $u->name, 'factor' => $u->factor])->all()];
        $row = fn (int $i, string $photo) => ['id' => $product->variants[$i]->id, 'sku' => $product->variants[$i]->sku, 'options' => $product->variants[$i]->options, 'price' => (string) $product->variants[$i]->price, 'photo' => $photo];
        $this->put(route('products.update', $product), $this->colours([$row(0, (string) $walnut->id), $row(1, (string) $walnut->id), $row(2, (string) $oak->id)], $units + ['remove_photos' => [$oak->id]]))->assertSessionHasNoErrors();
        $this->assertSame([$walnut->id, $walnut->id, null], $product->variants()->pluck('photo_id')->all());
        $this->assertStringContainsString('photo changed', ActivityLog::query()->where('event', ActivityEvent::ProductUpdated)->latest('id')->value('description'));
    }

    public function test_a_variant_cannot_take_a_photo_of_another_product(): void
    {
        $this->admin();
        $this->post(route('products.store'), $this->payload(['photos' => [UploadedFile::fake()->image('a.jpg', 400, 400)]]))->assertSessionHasNoErrors();
        $other = Product::query()->sole()->photos()->value('id');

        $this->post(route('products.store'), $this->colours([['options' => ['Colour' => 'Oak'], 'price' => '10', 'photo' => (string) $other], ['options' => ['Colour' => 'Walnut'], 'price' => '12', 'photo' => 'new:7']]))->assertSessionHasNoErrors();
        $this->assertSame([null, null], Product::query()->where('name', 'Velvet chair')->sole()->variants()->pluck('photo_id')->all());
        $this->post(route('products.store'), $this->colours([['options' => ['Colour' => 'Oak'], 'price' => '10', 'photo' => '../x']]))->assertSessionHasErrors('variants.0.photo');
    }

    public function test_list_filters_and_barcode_search(): void
    {
        $this->admin();
        $shop = $this->company('SHOP');
        $category = ProductCategory::query()->forceCreate(['company_id' => $shop->id, 'name' => 'Rice']);
        $brand = Brand::query()->forceCreate(['company_id' => $shop->id, 'name' => 'Sunrice']);
        $this->post(route('products.store'), $this->payload(['category_id' => $category->id, 'brand_id' => $brand->id]));
        $this->post(route('products.store'), $this->payload(['name' => 'Chickpeas 1 kg', 'variants' => [['price' => '4', 'barcodes' => []]]]));
        $rice = Product::query()->where('name', 'like', 'Basmati%')->sole();

        $this->get(route('products.index'))->assertOk()->assertSee('Basmati rice 5 kg')->assertSee('Chickpeas 1 kg');
        $this->get(route('products.index', ['category' => $category->id]))->assertSee('Basmati rice 5 kg')->assertDontSee('Chickpeas 1 kg');
        $this->get(route('products.index', ['q' => 'chick']))->assertDontSee('Basmati rice 5 kg')->assertSee('Chickpeas 1 kg');
        $this->get(route('products.index', ['q' => '9300000000011']))->assertRedirect(route('products.show', $rice));
    }

    public function test_archive_and_restore(): void
    {
        $this->admin();
        $this->post(route('products.store'), $this->payload());
        $product = Product::query()->sole();

        $this->post(route('products.archive', $product))->assertRedirect();
        $this->assertFalse($product->refresh()->active);
        $this->assertSame(0, $this->get(route('products.index'))->viewData('products')->total());
        $this->assertSame(1, $this->get(route('products.index', ['status' => 'archived']))->viewData('products')->total());

        $this->post(route('products.restore', $product))->assertRedirect();
        $this->assertTrue($product->refresh()->active);
    }

    public function test_duplicate_copies_details_but_not_skus_or_barcodes(): void
    {
        $this->admin();
        $this->post(route('products.store'), $this->payload(['variants' => [['sku' => 'RICE', 'price' => '18.5', 'barcodes' => ['u1' => '9300000000011']]]]));
        $product = Product::query()->sole();

        $this->get(route('products.create', ['from' => $product->id]))->assertOk()->assertSee('Duplicate Basmati rice 5 kg')->assertDontSee('9300000000011');
    }

    public function test_products_of_another_company_are_not_found(): void
    {
        $this->admin();
        $this->post(route('products.store'), $this->payload());
        $product = Product::query()->sole();

        $this->post(route('company.switch'), ['company_id' => $this->company('FOOD')->id]);
        $this->get(route('products.show', $product))->assertNotFound();
        $this->get(route('products.edit', $product))->assertNotFound();
        $this->get(route('products.create', ['from' => $product->id]))->assertNotFound();
        $this->post(route('products.archive', $product))->assertNotFound();
        $this->get(route('products.index'))->assertDontSee('Basmati rice 5 kg');
    }

    public function test_tax_code_and_category_must_belong_to_the_company(): void
    {
        $this->admin();
        $foodCategory = ProductCategory::query()->forceCreate(['company_id' => $this->company('FOOD')->id, 'name' => 'Food only']);

        $this->post(route('products.store'), $this->payload(['tax_code_id' => $this->gst('FOOD')]))->assertSessionHasErrors('tax_code_id');
        $this->post(route('products.store'), $this->payload(['category_id' => $foodCategory->id]))->assertSessionHasErrors('category_id');
    }

    public function test_users_without_permission_cannot_manage_products(): void
    {
        $this->admin();
        $this->post(route('products.store'), $this->payload());
        $product = Product::query()->sole();

        $this->customRole('SHOP', 'Viewer', ['products.view']);
        $this->actingAs($this->userWith(['SHOP' => 'custom_viewer']));

        $this->get(route('products.index'))->assertOk()->assertDontSee('Add product');
        $this->get(route('products.show', $product))->assertOk()->assertDontSee('Duplicate');
        $this->get(route('products.create'))->assertForbidden();
        $this->post(route('products.store'), $this->payload())->assertForbidden();
        $this->get(route('products.edit', $product))->assertForbidden();
        $this->post(route('products.archive', $product))->assertForbidden();
    }
}
