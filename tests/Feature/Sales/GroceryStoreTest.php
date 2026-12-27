<?php

namespace Tests\Feature\Sales;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductCategory;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Customers\Models\CustomerAccount;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Store\Notifications\StorePasswordReset;
use Database\Seeders\AnaShopCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class GroceryStoreTest extends TestCase
{
    use BuildsStock, BuildsTenants, RefreshDatabase;

    private ProductVariant $milk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTenants();
        $this->company('SHOP')->update(['gst_registered' => true, 'prices_include_gst' => true, 'delivery_fee' => 9]);
        $this->milk = $this->sku('SHOP', 'MILK-2L', ['name' => 'Full Cream Milk', 'type' => 'stock', 'active' => true, 'web_visible' => true, 'origin' => 'Product of Australia', 'allergens' => 'Contains milk.'], ['price' => 3.50, 'content_quantity' => 2, 'content_unit' => 'l']);
        $this->stockIn($this->milk, 'WH', 10, 2);
        $this->sku('FURN', 'SOFA-1', ['name' => 'Modern Sofa', 'type' => 'stock', 'active' => true, 'web_visible' => true], ['price' => 499]);
    }

    private function signUp(): CustomerAccount
    {
        $this->postJson(route('grocery.api.register'), ['name' => 'Sam Wu', 'email' => 'sam@home.test', 'phone' => '0400 222 333', 'password' => 'correct-horse-9', 'password_confirmation' => 'correct-horse-9'])->assertOk();

        return CustomerAccount::query()->where('email', 'sam@home.test')->firstOrFail();
    }

    public function test_ana_shop_runs_at_its_own_address_with_its_own_range(): void
    {
        $this->assertSame(url('/ana-shop'), route('grocery.app'));
        $this->get('/ana-shop')->assertOk()
            ->assertSee('data-shop="grocery"', false)
            ->assertSee('data-api="'.url('/ana-shop/api').'"', false)
            ->assertSee('ANA Shop — Everyday essentials for every home');
        $this->getJson('/ana-shop/api/session')->assertOk()->assertJsonPath('shop.name', 'ANA Shop');

        $catalog = $this->getJson('/ana-shop/api/catalog')->assertOk()->assertJsonPath('pricesShown', true)->json('products');
        $this->assertSame(['MILK-2L'], array_column($catalog, 'sku'), 'Only ANA Shop products, with public prices.');
        $this->assertSame(['$1.75 per L', '2 L', 'Product of Australia', 'Contains milk.'], [$catalog[0]['unitPrice'], $catalog[0]['size'], $catalog[0]['origin'], $catalog[0]['allergenNote']]);

        // The furniture shop still sells only furniture, and the landing page links to both.
        $this->assertSame(['SOFA-1'], array_column($this->getJson('/ana-furniture/api/catalog')->json('products'), 'sku'));
        $this->get('/')->assertSee(route('grocery.app'))->assertSee(route('furniture.app'));
    }

    public function test_shoppers_sign_up_and_order_straight_away(): void
    {
        $account = $this->signUp();
        $this->assertSame($this->company('SHOP')->id, $account->company_id);
        $this->assertTrue($account->isActive());

        $address = $this->postJson(route('grocery.api.account.addresses'), ['label' => 'Home', 'address' => '1 Test St', 'suburb' => 'Hornsby', 'state' => 'NSW', 'postcode' => '2077'])->json('id');
        $items = ['items' => [['productId' => $this->milk->id, 'unit' => 'pack', 'quantity' => 2]]];
        $this->postJson(route('grocery.api.checkout'), $items + ['deliveryMethod' => 'delivery', 'paymentMethod' => 'bank_transfer', 'destinations' => [['addressId' => $address]], 'phone' => '0400 222 333'])->assertOk();

        $order = SalesOrder::query()->firstOrFail();
        $this->assertSame([$this->company('SHOP')->id, 'web'], [$order->company_id, $order->channel]);
        $this->assertEquals(16, (float) $order->total, '2 × $3.50 + $9 delivery.');

        // An ANA Shop account doesn't sign in to the furniture shop.
        $this->getJson(route('furniture.api.orders'))->assertUnauthorized();
    }

    public function test_password_reset_link_opens_ana_shop(): void
    {
        Notification::fake();
        $account = $this->signUp();
        $this->flushSession();

        $this->postJson(route('grocery.api.password.forgot'), ['email' => 'sam@home.test'])->assertOk();
        Notification::assertSentTo($account, StorePasswordReset::class, fn (StorePasswordReset $n) => str_starts_with($n->toMail($account)->actionUrl, route('grocery.app').'#reset?'));
    }

    public function test_demo_seeder_adds_everyday_goods_with_photos_sales_and_gst_split(): void
    {
        Storage::fake('public');
        $this->seed(AnaShopCatalogSeeder::class);
        $shop = $this->company('SHOP');

        $products = Product::query()->where('company_id', $shop->id)->whereKeyNot($this->milk->product_id)->with('taxCode', 'photos', 'category')->get();
        $this->assertCount(105, $products);
        $this->assertTrue($products->every(fn (Product $p) => $p->photos->count() >= 2 && $p->web_visible));
        $this->assertSame(12, $products->whereNotNull('sale_percent')->count());
        $this->assertEqualsCanonicalizing(['Rice & Staples', 'Noodles & Pasta', 'Sauces & Spices', 'Snacks & Biscuits', 'Drinks', 'Personal Care', 'Laundry & Cleaning', 'Household'], $products->pluck('category.name')->unique()->values()->all());
        foreach (['Jasmine Rice' => 'FRE', 'Tea Bags' => 'FRE', 'Spring Water' => 'FRE', 'Sea Salt Potato Chips' => 'GST', 'Laundry Powder' => 'GST', 'Toilet Paper' => 'GST', 'Sweet Soy Sauce (Kecap Manis)' => 'FRE', 'Daily Shampoo' => 'GST', 'Sanitary Pads' => 'FRE'] as $name => $tax) {
            $this->assertSame($tax, $products->firstWhere('name', $name)->taxCode->code, $name);
        }
        $this->assertCount(105, glob(database_path('seeders/grocery/*.jpg')));
        // Every gallery photo belongs to a product.
        $this->assertSame(105 + count(glob(database_path('seeders/grocery/gallery/*.jpg'))), $products->sum(fn (Product $p) => $p->photos->count()));

        // Running again adds nothing.
        $this->seed(AnaShopCatalogSeeder::class);
        $this->assertSame(106, Product::query()->where('company_id', $shop->id)->count());
    }

    public function test_demo_seeder_hides_the_earlier_fresh_food_and_moves_what_stays(): void
    {
        Storage::fake('public');
        $shop = $this->company('SHOP');
        $pantry = ProductCategory::query()->forceCreate(['company_id' => $shop->id, 'name' => 'Pantry']);
        $mine = ProductCategory::query()->forceCreate(['company_id' => $shop->id, 'name' => 'Specials']);
        $web = ['type' => 'stock', 'active' => true, 'web_visible' => true];
        $bananas = $this->sku('SHOP', 'ANAS-BAN-CAV', ['name' => 'Bananas', 'featured' => true, 'sale_percent' => 10] + $web, ['price' => 3.9]);
        $flour = $this->sku('SHOP', 'ANAS-FLR-2K', ['name' => 'Plain Flour', 'category_id' => $pantry->id] + $web, ['price' => 3.5]);
        $honey = $this->sku('SHOP', 'ANAS-HON-500', ['name' => 'Raw Honey', 'category_id' => $mine->id] + $web, ['price' => 11.9]);
        $this->stockIn($bananas, 'WH', 5, 2);

        $this->seed(AnaShopCatalogSeeder::class);

        $gone = $bananas->product->fresh();
        $this->assertFalse($gone->web_visible);
        $this->assertTrue($gone->active, 'Staff can still sell what is left.');
        $this->assertNull($gone->sale_percent);
        $this->assertSame('Rice & Staples', $flour->product->fresh()->category->name);
        $this->assertSame('Specials', $honey->product->fresh()->category->name, 'A category staff chose stays.');
        $this->assertTrue($this->milk->product->fresh()->web_visible, 'Products staff added stay.');
    }
}
