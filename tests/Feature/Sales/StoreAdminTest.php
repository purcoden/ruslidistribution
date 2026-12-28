<?php

namespace Tests\Feature\Sales;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductCategory;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Sales\Models\PriceBreak;
use App\Modules\Sales\Models\PromoCode;
use App\Support\Enums\Role;
use Database\Seeders\AnaFoodsCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class StoreAdminTest extends TestCase
{
    use BuildsStock, BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTenants();
    }

    private function as(Role $role): void
    {
        $user = $this->userWith(['FOOD' => $role]);
        $this->actingAs($user)->post(route('company.switch'), ['company_id' => $this->company('FOOD')->id]);
    }

    public function test_store_settings_and_promo_codes(): void
    {
        $this->as(Role::Cashier);
        $this->get(route('settings.store'))->assertForbidden();

        $this->as(Role::Administrator);
        $this->get(route('settings.store'))->assertOk()->assertSee('Points per $1 spent');
        $this->get(route('settings.promotions'))->assertOk()->assertSee('Promo codes');
        $this->put(route('settings.store.update'), ['delivery_fee' => '12.50', 'free_delivery_over' => '300', 'free_delivery_match' => 'any', 'pos_max_discount' => '7.5'])->assertRedirect(route('settings.store'));
        $company = $this->company('FOOD')->fresh();
        $this->assertSame([12.5, 300.0, 7.5], [(float) $company->delivery_fee, (float) $company->free_delivery_over, (float) $company->pos_max_discount]);

        $this->post(route('settings.store.promos.store'), ['code' => ' winter 10 ', 'percent' => '10', 'valid_until' => today()->addWeek()->toDateString()])->assertRedirect();
        $promo = PromoCode::query()->firstOrFail();
        $this->assertSame('WINTER10', $promo->code);
        $this->post(route('settings.store.promos.store'), ['code' => 'WINTER10', 'percent' => '5'])->assertSessionHasErrors('code');
        $this->post(route('settings.store.promos.store'), ['code' => 'BIG', 'percent' => '80'])->assertSessionHasErrors('percent');

        $this->get(route('settings.store.promos.edit', $promo))->assertOk();
        $this->put(route('settings.store.promos.update', $promo), ['code' => 'WINTER10', 'percent' => '12', 'active' => '0'])->assertRedirect();
        $this->assertFalse($promo->fresh()->active);
        $this->assertEquals(12, $promo->fresh()->percent);

        // Another company's promo is out of reach.
        $other = PromoCode::query()->forceCreate(['company_id' => $this->company('SHOP')->id, 'code' => 'SHOPX', 'percent' => 5]);
        $this->get(route('settings.store.promos.edit', $other))->assertNotFound();
    }

    public function test_quantity_prices_on_the_product_page(): void
    {
        $variant = $this->sku('FOOD', 'CRK', ['name' => 'Crackers', 'type' => 'stock'], ['price' => 1]);
        $product = $variant->product;
        $carton = $product->units()->create(['name' => 'Carton', 'factor' => 20, 'sort' => 1]);

        $this->as(Role::Administrator);
        $this->get(route('products.show', $product))->assertOk()->assertSee('Quantity prices');

        $this->put(route('products.price-breaks', $product), ['breaks' => [['variant_id' => $variant->id, 'unit_id' => $carton->id, 'min_quantity' => 1, 'price' => 25]]])
            ->assertSessionHasErrors('breaks.0.price');
        $this->put(route('products.price-breaks', $product), ['breaks' => [
            ['variant_id' => $variant->id, 'unit_id' => $carton->id, 'min_quantity' => 1, 'price' => 18],
            ['variant_id' => $variant->id, 'unit_id' => $carton->id, 'min_quantity' => 5, 'price' => 17],
        ]])->assertRedirect(route('products.show', $product));
        $this->assertSame(2, PriceBreak::query()->count());

        $this->put(route('products.price-breaks', $product), ['breaks' => []])->assertRedirect();
        $this->assertSame(0, PriceBreak::query()->count());

        $this->as(Role::Cashier);
        $this->put(route('products.price-breaks', $product), ['breaks' => []])->assertForbidden();
    }

    public function test_ana_foods_seeder_builds_the_store_catalogue_once(): void
    {
        Storage::fake('public');
        $this->seed(AnaFoodsCatalogSeeder::class);
        $food = $this->company('FOOD');
        // Hidden from the store, or with old photos: running it again puts that right without adding products.
        Product::query()->where('company_id', $food->id)->update(['web_visible' => false]);
        $this->seed(AnaFoodsCatalogSeeder::class);

        $this->assertSame(8, Product::query()->where('company_id', $food->id)->count());
        $variant = ProductVariant::query()->where('sku', 'ANF-GTS-120L')->firstOrFail();
        $this->assertTrue($variant->product->featured);
        $this->assertSame(3, $variant->product->photos()->count());
        $this->assertSame([1.0, 5.0, 15.0], PriceBreak::query()->where('variant_id', $variant->id)->orderBy('min_quantity')->pluck('min_quantity')->map(fn ($v) => (float) $v)->all());

        $catalog = $this->getJson(route('store.api.catalog'))->assertOk();
        $this->assertCount(8, $catalog->json('products'));
        $this->assertSame('Long Fish Crackers — 120g', collect($catalog->json('products'))->firstWhere('sku', 'ANF-GTS-120L')['name']);
        $this->assertCount(3, collect($catalog->json('products'))->firstWhere('sku', 'ANF-GTS-120L')['images']);
        $this->assertDoesNotMatchRegularExpression('/bangka|getes|muntok/i', $catalog->getContent());
    }

    public function test_the_old_regional_wording_is_replaced_but_not_what_staff_wrote(): void
    {
        $food = $this->company('FOOD');
        $category = ProductCategory::query()->forceCreate(['company_id' => $food->id, 'name' => 'Fish Crackers (Getes)']);
        $seeded = $this->sku('FOOD', 'ANF-PEP-600W', ['name' => 'Bangka White Peppercorns — 600g', 'type' => 'stock', 'active' => true], ['price' => 4])->product;
        $seeded->forceFill(['origin' => 'Bangka, Indonesia', 'category_id' => $category->id, 'description' => 'Our own words.'])->save();

        (require database_path('migrations/2027_01_16_000100_use_general_wording_for_ana_foods_products.php'))->up();

        $seeded = $seeded->fresh();
        $this->assertSame(['White Peppercorns — 600g', 'Indonesia', 'Our own words.'], [$seeded->name, $seeded->origin, $seeded->description]);
        $this->assertSame('Fish Crackers', $category->fresh()->name);
    }
}
