<?php

namespace Tests\Feature\Sales;

use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Customers\Models\CustomerAccount;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesOrderLine;
use App\Modules\Store\Models\StoreTestimonial;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class ProductSaleTest extends TestCase
{
    use BuildsStock, BuildsTenants, RefreshDatabase;

    private ProductVariant $sofa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTenants();
        $this->company('FURN')->update(['gst_registered' => true, 'prices_include_gst' => true, 'delivery_fee' => null]);
        $this->sofa = $this->sku('FURN', 'SOFA-1', ['name' => 'Modern Sofa', 'type' => 'stock', 'active' => true, 'web_visible' => true], ['price' => 500]);
        $this->stockIn($this->sofa, 'WH', 5, 200);
    }

    private function item(): array
    {
        return collect($this->getJson(route('furniture.api.catalog'))->json('products'))->firstWhere('sku', 'SOFA-1');
    }

    private function signIn(): CustomerAccount
    {
        $this->postJson(route('furniture.api.register'), ['name' => 'Alex Lee', 'email' => 'alex@home.test', 'phone' => '0400 111 222', 'password' => 'correct-horse-9', 'password_confirmation' => 'correct-horse-9'])->assertOk();

        return CustomerAccount::query()->where('email', 'alex@home.test')->firstOrFail();
    }

    public function test_a_sale_lowers_the_price_shown_and_charged_while_it_runs(): void
    {
        $product = $this->sofa->product;
        $product->forceFill(['sale_percent' => 20, 'sale_ends_on' => today()->addWeek()])->save();

        $item = $this->item();
        $this->assertEquals(400, $item['pricePerPack']);
        $this->assertEquals(500, $item['listPricePerPack']);
        $this->assertEquals(['percent' => 20, 'endsOn' => today()->addWeek()->toDateString()], $item['sale']);

        $this->signIn();
        $address = $this->postJson(route('furniture.api.account.addresses'), ['label' => 'Home', 'address' => '1 Test St', 'suburb' => 'Hornsby', 'state' => 'NSW', 'postcode' => '2077'])->json('id');
        $this->postJson(route('furniture.api.checkout'), ['items' => [['productId' => $this->sofa->id, 'unit' => 'pack', 'quantity' => 1]], 'deliveryMethod' => 'delivery', 'paymentMethod' => 'bank_transfer', 'destinations' => [['addressId' => $address]], 'phone' => '0400 111 222'])->assertOk();
        $line = SalesOrderLine::query()->firstOrFail();
        $this->assertEquals(400, (float) $line->unit_price);
        $this->assertSame('sale', $line->price_source);

        // Not started yet, or over: the normal price.
        $product->forceFill(['sale_starts_on' => today()->addDay()])->save();
        $this->assertEquals(500, $this->item()['pricePerPack']);
        $this->assertNull($this->item()['sale']);
        $product->forceFill(['sale_starts_on' => null, 'sale_ends_on' => today()->subDay()])->save();
        $this->assertEquals(500, $this->item()['pricePerPack']);
    }

    public function test_staff_put_products_on_sale_and_end_it(): void
    {
        $this->actingAs($this->userWith(['FURN' => Role::Sales]))->post(route('company.switch'), ['company_id' => $this->company('FURN')->id]);
        $this->post(route('settings.store.sales.store'), ['product_id' => $this->sofa->product_id, 'sale_percent' => 20])->assertForbidden();

        $this->actingAs($this->userWith(['FURN' => Role::Administrator]))->post(route('company.switch'), ['company_id' => $this->company('FURN')->id]);
        $foreign = $this->sku('FOOD', 'RICE-1');
        $this->post(route('settings.store.sales.store'), ['product_id' => $foreign->product_id, 'sale_percent' => 20])->assertSessionHasErrors('product_id');
        $this->post(route('settings.store.sales.store'), ['product_id' => $this->sofa->product_id, 'sale_percent' => 95])->assertSessionHasErrors('sale_percent');
        $this->post(route('settings.store.sales.store'), ['product_id' => $this->sofa->product_id, 'sale_percent' => 20, 'sale_ends_on' => today()->subDay()->toDateString()])->assertSessionHasErrors('sale_ends_on');

        $this->post(route('settings.store.sales.store'), ['product_id' => $this->sofa->product_id, 'sale_percent' => '15', 'sale_ends_on' => today()->addDays(10)->toDateString()])
            ->assertSessionHasNoErrors()->assertRedirect(route('settings.promotions'));
        $this->assertEquals(15, (float) $this->sofa->product->fresh()->sale_percent);
        $this->get(route('settings.promotions'))->assertOk()->assertSee('Modern Sofa')->assertSee('On sale');

        $this->delete(route('settings.store.sales.destroy', $this->sofa->product_id))->assertRedirect();
        $this->assertNull($this->sofa->product->fresh()->sale_percent);
        $this->delete(route('settings.store.sales.destroy', $foreign->product_id))->assertNotFound();
    }

    public function test_signed_in_shoppers_send_reviews_that_wait_for_staff(): void
    {
        $review = ['quote' => 'Lovely sofa, delivered on time.', 'rating' => 5, 'location' => 'Hornsby', 'product_id' => $this->sofa->product_id];
        $this->postJson(route('furniture.api.testimonials.store'), $review)->assertUnauthorized();

        $account = $this->signIn();
        $this->postJson(route('furniture.api.testimonials.store'), ['quote' => 'Short', 'rating' => 9])->assertJsonValidationErrors(['quote', 'rating']);
        $this->postJson(route('furniture.api.testimonials.store'), $review)->assertCreated();

        $testimonial = StoreTestimonial::query()->firstOrFail();
        $this->assertSame(['Alex L.', 'Hornsby', false, $account->id, $this->company('FURN')->id], [$testimonial->name, $testimonial->location, $testimonial->published, $testimonial->customer_account_id, $testimonial->company_id]);
        $this->getJson(route('furniture.api.session'))->assertJsonCount(0, 'content.testimonials');

        // One review per product, always about a product.
        $this->postJson(route('furniture.api.testimonials.store'), $review)->assertJsonValidationErrors('product_id');
        $this->postJson(route('furniture.api.testimonials.store'), ['product_id' => null] + $review)->assertJsonValidationErrors('product_id');
    }

    public function test_product_reviews_show_on_the_product_and_the_home_page(): void
    {
        $account = $this->signIn();
        $write = fn (ProductVariant $v) => $this->postJson(route('furniture.api.testimonials.store'), ['quote' => 'Lovely piece, delivered on time.', 'rating' => 4, 'product_id' => $v->product_id])->assertCreated();
        $lamp = $this->sku('FURN', 'LAMP-1', ['name' => 'Floor Lamp', 'type' => 'stock', 'active' => true, 'web_visible' => true], ['price' => 90]);

        // Only a shopper with a confirmed or completed order for that product is a verified buyer.
        $this->stockIn($lamp, 'WH', 5, 40);
        $address = $this->postJson(route('furniture.api.account.addresses'), ['label' => 'Home', 'address' => '1 Test St', 'suburb' => 'Hornsby', 'state' => 'NSW', 'postcode' => '2077'])->json('id');
        $this->postJson(route('furniture.api.checkout'), ['items' => [['productId' => $lamp->id, 'unit' => 'pack', 'quantity' => 1]], 'deliveryMethod' => 'delivery', 'paymentMethod' => 'bank_transfer', 'destinations' => [['addressId' => $address]], 'phone' => '0400 111 222'])->assertOk();
        $order = SalesOrder::query()->firstOrFail();
        $order->forceFill(['status' => 'cancelled'])->save();
        $write($lamp);
        $this->assertFalse(StoreTestimonial::query()->firstOrFail()->verified_purchase);
        $order->forceFill(['status' => 'confirmed'])->save();
        StoreTestimonial::query()->delete();
        $write($lamp);
        $write($this->sofa);
        $this->assertSame([true, false], StoreTestimonial::query()->orderBy('id')->pluck('verified_purchase')->all());

        $reviews = route('furniture.api.products.reviews', $lamp->product_id);
        $this->getJson($reviews)->assertOk()->assertJsonPath('count', 0);
        StoreTestimonial::query()->update(['published' => true]);

        $this->getJson($reviews)->assertJsonPath('count', 1)->assertJsonPath('average', 4)
            ->assertJsonPath('reviews.0.productName', 'Floor Lamp')->assertJsonPath('reviews.0.verified', true)->assertJsonMissing(['customer_account_id' => $account->id]);
        $this->getJson(route('furniture.api.session'))->assertJsonCount(2, 'content.testimonials')->assertJsonPath('content.reviewSummary.count', 2);
        $this->assertEquals(['average' => 4, 'count' => 1], $this->item()['rating'], 'The sofa has its own rating.');

        // Another shop doesn't see them.
        $this->getJson(route('grocery.api.products.reviews', $lamp->product_id))->assertJsonPath('count', 0);
    }
}
