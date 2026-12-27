<?php

namespace Tests\Feature\Sales;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductPhoto;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerAccount;
use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Sales\Models\PaymentTerm;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Store\Notifications\StorePasswordReset;
use App\Notifications\SystemNotification;
use App\Support\Enums\Role;
use Database\Seeders\AnaFurnitureCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class FurnitureStoreTest extends TestCase
{
    use BuildsStock, BuildsTenants, RefreshDatabase;

    private ProductVariant $green;

    private ProductVariant $beige;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTenants();
        $furn = $this->company('FURN');
        $furn->update(['gst_registered' => true, 'prices_include_gst' => true, 'delivery_fee' => 55]);
        $this->green = $this->sku('FURN', 'SOFA-G', ['name' => 'Modern Sofa', 'type' => 'stock', 'active' => true, 'web_visible' => true, 'featured' => true], ['price' => 499, 'options' => ['Colour' => 'Green'], 'width_cm' => 210, 'height_cm' => 85, 'length_cm' => 90]);
        $this->beige = ProductVariant::query()->forceCreate(['company_id' => $furn->id, 'product_id' => $this->green->product_id, 'sku' => 'SOFA-B', 'options' => ['Colour' => 'Beige'], 'price' => 529]);
        $this->stockIn($this->green, 'WH', 5, 250);
        $this->stockIn($this->beige, 'WH', 2, 260);
    }

    private function signUp(array $over = []): array
    {
        return $over + ['name' => 'Alex Lee', 'email' => 'Alex@Home.test', 'phone' => '0400 111 222', 'password' => 'correct-horse-9', 'password_confirmation' => 'correct-horse-9'];
    }

    private function shopper(): CustomerAccount
    {
        $this->postJson(route('furniture.api.register'), $this->signUp())->assertOk();

        return CustomerAccount::query()->where('email', 'alex@home.test')->firstOrFail();
    }

    public function test_the_shop_lives_at_ana_furniture_and_the_landing_page_links_to_it(): void
    {
        $this->assertSame(url('/ana-furniture'), route('furniture.app'));
        $this->get('/ana-furniture')->assertOk()
            ->assertSee('data-api="'.url('/ana-furniture/api').'"', false);
        $this->getJson('/ana-furniture/api/session')->assertOk()
            ->assertJsonPath('shop.name', 'ANA Furniture')
            ->assertJsonPath('shop.retail', true)
            ->assertJsonPath('customer', null);

        $this->get('/')->assertOk()->assertSee(route('furniture.app'));
    }

    public function test_guests_see_retail_prices_with_options_and_dimensions(): void
    {
        ProductPhoto::query()->forceCreate(['product_id' => $this->green->product_id, 'path' => 'products/sofa.jpg', 'sort' => 0]);

        $res = $this->getJson(route('furniture.api.catalog'))->assertOk()->assertJsonPath('pricesShown', true);
        $green = collect($res->json('products'))->firstWhere('sku', 'SOFA-G');

        $this->assertEquals(499, $green['pricePerPack']);
        $this->assertSame((string) $this->green->product_id, $green['productId']);
        $this->assertSame('Modern Sofa', $green['productName']);
        $this->assertSame(['Colour' => 'Green'], $green['options']);
        $this->assertEquals(['width' => 210, 'height' => 85, 'depth' => 90], $green['dimensions']);
        $this->assertSame(5, $green['stockPacks']);
        $this->assertCount(1, $green['images']);
        $this->assertCount(2, $res->json('products'));
        // Only this company's goods: ANA Food's trade shop keeps its prices to signed-in customers.
        $this->getJson(route('store.api.catalog'))->assertOk()->assertJsonPath('pricesShown', false);
    }

    public function test_sign_up_creates_an_active_private_customer_and_signs_in(): void
    {
        $this->postJson(route('furniture.api.register'), $this->signUp())->assertOk()->assertJsonPath('signedIn', true);

        $account = CustomerAccount::query()->where('email', 'alex@home.test')->firstOrFail();
        $this->assertSame('active', $account->status);
        $this->assertSame($this->company('FURN')->id, $account->company_id);
        $this->assertSame('individual', $account->customer->type);
        $this->assertSame('active', CustomerProfile::query()->where('customer_id', $account->customer_id)->value('status'));
        $this->assertAuthenticatedAs($account, 'customer');

        $this->getJson(route('furniture.api.session'))->assertJsonPath('customer.name', 'Alex Lee')
            ->assertJsonPath('customer.email', 'alex@home.test');
    }

    public function test_sign_up_refuses_taken_emails_and_weak_passwords(): void
    {
        $this->shopper();
        $this->flushSession();
        $this->postJson(route('furniture.api.register'), $this->signUp())->assertJsonValidationErrors('email');

        Customer::query()->create(['type' => 'individual', 'name' => 'Walk-in', 'email' => 'known@home.test']);
        $this->postJson(route('furniture.api.register'), $this->signUp(['email' => 'known@home.test']))->assertJsonValidationErrors('email');
        $this->postJson(route('furniture.api.register'), $this->signUp(['email' => 'new@home.test', 'password' => 'short', 'password_confirmation' => 'short']))->assertJsonValidationErrors('password');
    }

    public function test_accounts_stay_in_their_own_shop(): void
    {
        $account = $this->shopper();
        $this->flushSession();

        // A furniture login can't open the ANA Food trade shop, and the other way round.
        $this->postJson(route('store.api.login'), ['email' => 'alex@home.test', 'password' => 'correct-horse-9'])->assertJsonValidationErrors('email');
        $this->actingAs($account, 'customer')->getJson(route('store.api.orders'))->assertUnauthorized();

        $this->flushSession();
        $this->postJson(route('furniture.api.login'), ['email' => 'alex@home.test', 'password' => 'correct-horse-9'])->assertOk();
        $this->getJson(route('furniture.api.orders'))->assertOk()->assertJsonCount(0, 'orders');
    }

    public function test_checkout_places_a_web_order_paid_up_front(): void
    {
        PaymentTerm::query()->forceCreate(['company_id' => $this->company('FURN')->id, 'name' => '14 days', 'type' => 'net', 'days' => 14, 'is_default' => true]);
        $this->shopper();

        $methods = collect($this->getJson(route('furniture.api.session'))->json('customer.paymentMethods'))->pluck('id');
        $this->assertNotContains('account', $methods, 'The company default term does not put shoppers on account.');

        $address = $this->postJson(route('furniture.api.account.addresses'), ['label' => 'Home', 'address' => '1 Test St', 'suburb' => 'Hornsby', 'state' => 'NSW', 'postcode' => '2077'])->assertOk()->json('id');
        $items = ['items' => [['productId' => $this->green->id, 'unit' => 'pack', 'quantity' => 2]]];

        // Prices include GST: 2 × $499 + $55 delivery.
        $this->postJson(route('furniture.api.quote'), $items + ['deliveryMethod' => 'delivery'])->assertOk()->assertJsonPath('totals.grandTotal', 1053);

        $this->postJson(route('furniture.api.checkout'), $items + ['deliveryMethod' => 'delivery', 'paymentMethod' => 'account', 'destinations' => [['addressId' => $address]]])->assertJsonValidationErrors('paymentMethod');
        $res = $this->postJson(route('furniture.api.checkout'), $items + ['deliveryMethod' => 'delivery', 'paymentMethod' => 'bank_transfer', 'destinations' => [['addressId' => $address]], 'phone' => '0400 111 222'])->assertOk();

        $order = SalesOrder::query()->firstOrFail();
        $this->assertSame($this->company('FURN')->id, $order->company_id);
        $this->assertSame('web', $order->channel);
        $this->assertEquals(1053, (float) $order->total);
        $res->assertJsonPath('order.orderNumber', $order->number);

        $this->getJson(route('furniture.api.orders'))->assertOk()->assertJsonPath('orders.0.orderNumber', $order->number);
    }

    public function test_pick_up_is_named_for_the_store(): void
    {
        $this->shopper();
        $labels = collect($this->getJson(route('furniture.api.session'))->json('shop.deliveryMethods'))->pluck('label', 'id');
        $this->assertSame('Pick up from our store', $labels['pickup']);

        $this->postJson(route('furniture.api.checkout'), ['items' => [['productId' => $this->beige->id, 'unit' => 'pack', 'quantity' => 1]], 'deliveryMethod' => 'pickup', 'paymentMethod' => 'cod'])
            ->assertOk()->assertJsonPath('order.deliveryMethod', 'Store pick-up');
    }

    public function test_the_wishlist_and_items_of_another_company_are_refused(): void
    {
        $this->shopper();
        $this->postJson(route('furniture.api.favorites.toggle'), ['productId' => $this->green->id])->assertOk()->assertJsonPath('ids', [(string) $this->green->id]);

        $rice = $this->sku('FOOD', 'RICE', ['name' => 'Rice', 'type' => 'stock', 'active' => true, 'web_visible' => true], ['price' => 10]);
        $this->postJson(route('furniture.api.favorites.toggle'), ['productId' => $rice->id])->assertJsonValidationErrors('productId');
        $this->postJson(route('furniture.api.quote'), ['items' => [['productId' => $rice->id, 'unit' => 'pack', 'quantity' => 1]]])->assertJsonValidationErrors('items.0.productId');
    }

    public function test_password_reset_link_opens_the_furniture_shop(): void
    {
        Notification::fake();
        $account = $this->shopper();
        $this->flushSession();

        $this->postJson(route('furniture.api.password.forgot'), ['email' => 'alex@home.test'])->assertOk();
        Notification::assertSentTo($account, StorePasswordReset::class, function (StorePasswordReset $n) use ($account) {
            $mail = $n->toMail($account);

            return str_starts_with($mail->actionUrl, route('furniture.app').'#reset?') && str_contains($mail->subject, 'ANA Furniture');
        });
    }

    public function test_contact_messages_need_no_business_name(): void
    {
        $this->postJson(route('furniture.api.enquiry'), ['fullName' => 'Alex', 'email' => 'alex@home.test', 'phone' => '0400 111 222', 'notes' => 'Is the sofa in stock?'])->assertOk();
        $this->postJson(route('store.api.enquiry'), ['fullName' => 'Alex', 'email' => 'alex@home.test', 'phone' => '0400 111 222'])->assertJsonValidationErrors('businessName');
    }

    public function test_a_long_quote_request_reaches_staff_in_full(): void
    {
        Notification::fake();
        $admin = $this->userWith(['FURN' => Role::Administrator]);
        $notes = str_repeat('Dining chair, oak. ', 45).'Last line.';
        $this->postJson(route('furniture.api.enquiry'), ['fullName' => 'Alex', 'businessName' => 'Studio A', 'email' => 'alex@home.test', 'phone' => '0400 111 222', 'notes' => $notes])->assertOk();

        $sent = Notification::sent($admin, SystemNotification::class)->sole()->toArray($admin);
        $this->assertStringContainsString('Studio A', $sent['title']);
        $this->assertStringContainsString($notes, $sent['body']);
    }

    public function test_the_demo_catalogue_adds_each_category_once_with_real_photos(): void
    {
        Storage::fake('public');
        $this->seed(AnaFurnitureCatalogSeeder::class);
        $furn = $this->company('FURN');
        $armchair = Product::query()->where('company_id', $furn->id)->where('name', 'Modern Armchair')->firstOrFail();
        $firstPhoto = $armchair->photos()->value('path');

        $this->seed(AnaFurnitureCatalogSeeder::class);

        $products = Product::query()->where('company_id', $furn->id)->whereHas('variants', fn ($q) => $q->where('sku', 'like', 'ANAF-%'))->with('category', 'photos')->get();
        $this->assertSame(62, $products->count());
        foreach (['Sofa', 'Chair', 'Table', 'Bed', 'Storage', 'Lighting'] as $category) {
            $this->assertGreaterThanOrEqual(6, $products->where('category.name', $category)->count(), $category);
        }
        $this->assertTrue($armchair->web_visible && $armchair->has_variants);
        $this->assertSame(['Grey', 'Green', 'Beige', 'Brown'], $armchair->variants()->orderBy('sort')->get()->pluck('options.Colour')->all());
        // Running again swaps in the current photos rather than adding more, and every gallery photo belongs to a product.
        $this->assertSame(3, $armchair->photos()->count());
        $this->assertSame(12, Product::query()->where('company_id', $furn->id)->whereNotNull('sale_percent')->count());
        Storage::disk('public')->assertMissing($firstPhoto);
        Storage::disk('public')->assertExists($armchair->photos()->value('path'));
        $this->assertSame(62, count(glob(database_path('seeders/furniture/*.jpg'))));
        $this->assertSame(62 + count(glob(database_path('seeders/furniture/gallery/*.jpg'))), $products->sum(fn (Product $p) => $p->photos->count()));

        $item = collect($this->getJson(route('furniture.api.catalog'))->json('products'))->firstWhere('sku', 'ANAF-ARM-GRN');
        $this->assertSame(['width' => 78, 'height' => 80, 'depth' => 75], $item['dimensions']);
    }
}
