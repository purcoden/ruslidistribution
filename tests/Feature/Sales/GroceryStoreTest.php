<?php

namespace Tests\Feature\Sales;

use App\Modules\Catalog\Models\Product;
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
            ->assertSee('ANA Shop — Groceries and everyday essentials');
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
        $this->postJson(route('grocery.api.checkout'), $items + ['deliveryMethod' => 'delivery', 'paymentMethod' => 'bank_transfer', 'addressId' => $address, 'phone' => '0400 222 333'])->assertOk();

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

    public function test_demo_seeder_adds_groceries_with_photos_sales_and_gst_split(): void
    {
        Storage::fake('public');
        $this->seed(AnaShopCatalogSeeder::class);
        $shop = $this->company('SHOP');

        $products = Product::query()->where('company_id', $shop->id)->whereKeyNot($this->milk->product_id)->with('taxCode', 'photos')->get();
        $this->assertCount(72, $products);
        $this->assertTrue($products->every(fn (Product $p) => $p->photos->count() === 3 && $p->web_visible));
        $this->assertSame(12, $products->whereNotNull('sale_percent')->count());
        $this->assertSame('FRE', $products->firstWhere('name', 'Bananas')->taxCode->code);
        $this->assertSame('GST', $products->firstWhere('name', 'Sea Salt Potato Chips')->taxCode->code);
        $this->assertSame('FRE', $products->firstWhere('name', 'Spring Water')->taxCode->code);
        $this->assertSame('GST', $products->firstWhere('name', 'Toilet Paper')->taxCode->code);
        $this->assertSame(72 * 1, count(glob(database_path('seeders/grocery/*.jpg'))));
        $this->assertSame(72 * 2, count(glob(database_path('seeders/grocery/gallery/*.jpg'))));

        // Running again adds nothing.
        $this->seed(AnaShopCatalogSeeder::class);
        $this->assertSame(73, Product::query()->where('company_id', $shop->id)->count());
    }
}
