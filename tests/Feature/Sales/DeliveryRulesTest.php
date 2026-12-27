<?php

namespace Tests\Feature\Sales;

use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerAccount;
use App\Modules\Organization\Models\Company;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Support\Distance;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

/** The delivery fee, entered with GST, and what makes it free: distance, quantity or amount, per address. */
class DeliveryRulesTest extends TestCase
{
    use BuildsStock, BuildsTenants, RefreshDatabase;

    private Company $food;

    private ProductVariant $rice;

    private CustomerAccount $account;

    private const RYDE = ['suburb' => 'Ryde', 'postcode' => '2112'];

    private const NEWCASTLE = ['suburb' => 'Newcastle', 'postcode' => '2300'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTenants();
        $this->food = $this->company('FOOD');
        $this->food->update(['gst_registered' => true, 'prices_include_gst' => false, 'suburb' => 'Parramatta', 'state' => 'NSW', 'postcode' => '2150', 'delivery_fee' => 16]);
        $this->rice = $this->sku('FOOD', 'RICE', ['name' => 'Jasmine rice', 'type' => 'stock', 'active' => true, 'web_visible' => true], ['price' => 10]);
        $this->rice->product->units()->create(['name' => 'Carton', 'factor' => 10, 'sort' => 1]);
        $this->stockIn($this->rice, 'WH', 1000, 1);

        $customer = Customer::query()->create(['type' => 'business', 'name' => 'Corner Cafe', 'email' => 'cafe@example.test', 'phone' => '0400 000 000']);
        $customer->profiles()->create(['company_id' => $this->food->id, 'code' => 'C1', 'status' => 'active']);
        $this->account = CustomerAccount::query()->create(['company_id' => $this->food->id, 'customer_id' => $customer->id, 'name' => 'Sam', 'email' => 'cafe@example.test', 'password' => 'correct-horse-9', 'status' => 'active'])->fresh();
        $this->actingAs($this->account, 'customer');
    }

    /** @param  list<array<string, mixed>>  $places */
    private function fees(array $places, float $quantity = 1, string $unit = 'pack'): array
    {
        $items = array_map(fn ($i) => ['productId' => $this->rice->id, 'unit' => $unit, 'quantity' => $quantity, 'destination' => $i], array_keys($places));

        return array_column($this->postJson(route('store.api.quote'), ['items' => $items, 'deliveryMethod' => 'delivery', 'places' => $places])->assertOk()->json('deliveries'), 'fee');
    }

    public function test_distances_between_suburbs(): void
    {
        $parramatta = ['suburb' => 'Parramatta', 'postcode' => '2150'];
        $this->assertEqualsWithDelta(9, Distance::km($parramatta, self::RYDE), 2);
        $this->assertEqualsWithDelta(117, Distance::km($parramatta, self::NEWCASTLE), 8);
        // A misspelt suburb falls back to the middle of the postcode; an unknown postcode has no distance.
        $this->assertEqualsWithDelta(9, Distance::km($parramatta, ['suburb' => 'Rydde', 'postcode' => '2112']), 3);
        $this->assertNull(Distance::km($parramatta, ['suburb' => 'Nowhere', 'postcode' => '1999']));
        $this->assertNull(Distance::km($parramatta, []));
    }

    public function test_an_address_within_the_radius_is_free_and_each_address_counts_on_its_own(): void
    {
        $this->food->update(['free_delivery_km' => 25]);

        $this->assertEquals([0, 16], $this->fees([self::RYDE, self::NEWCASTLE]));
        // Until an address is chosen the fee stands.
        $this->assertEquals([16], $this->fees([[]]));

        // Without a starting point the rule neither works nor is promised.
        $this->food->update(['postcode' => null]);
        $this->assertEquals([16], $this->fees([self::RYDE]));
        $this->getJson(route('store.api.session'))->assertJsonPath('shop.freeDelivery', null);

        $this->food->update(['delivery_from_suburb' => 'Newcastle', 'delivery_from_postcode' => '2300']);
        $this->assertEquals([16, 0], $this->fees([self::RYDE, self::NEWCASTLE]));
        $this->getJson(route('store.api.session'))->assertJsonPath('shop.freeDelivery', 'Free delivery within 25 km of Newcastle');
    }

    public function test_enough_cartons_make_it_free_and_loose_packs_count_towards_them(): void
    {
        $this->food->update(['free_delivery_min_qty' => 5]);

        $this->assertEquals([16], $this->fees([self::NEWCASTLE], 4, 'carton'));
        $this->assertEquals([0], $this->fees([self::NEWCASTLE], 5, 'carton'));
        $this->assertEquals([16], $this->fees([self::NEWCASTLE], 49));
        $this->assertEquals([0], $this->fees([self::NEWCASTLE], 50));
    }

    public function test_rules_can_be_needed_together(): void
    {
        $this->food->update(['free_delivery_km' => 25, 'free_delivery_min_qty' => 5, 'free_delivery_over' => 1000]);
        $this->assertEquals([0], $this->fees([self::RYDE]));
        $this->getJson(route('store.api.session'))->assertJsonPath('shop.freeDelivery', 'Free delivery within 25 km of Parramatta, with 5 or more cartons, or on orders over $1,000.00')
            ->assertJsonPath('shop.freeDeliveryOver', 1000);

        $this->food->update(['free_delivery_match' => 'all', 'free_delivery_over' => null]);
        $this->assertEquals([16, 16], $this->fees([self::RYDE, self::NEWCASTLE], 1, 'carton'));
        $this->assertEquals([0, 16], $this->fees([self::RYDE, self::NEWCASTLE], 5, 'carton'));
    }

    public function test_the_fee_has_gst_in_it_from_checkout_to_invoice_and_pick_up_is_free(): void
    {
        $cart = ['items' => [['productId' => $this->rice->id, 'unit' => 'pack', 'quantity' => 1]], 'paymentMethod' => 'pay_now', 'phone' => '0400 111 222'];
        $this->postJson(route('store.api.checkout'), $cart + ['deliveryMethod' => 'delivery', 'destinations' => [
            ['recipient' => 'Kim', 'phone' => '0400 222 333', 'address' => '9 Other St', 'state' => 'NSW'] + self::NEWCASTLE]])
            ->assertOk()->assertJsonPath('order.shippingFee', 16);

        $order = SalesOrder::query()->sole();
        $goods = (float) $order->lines()->sum('total');
        $this->assertEquals([14.55, 1.45, round($goods + 16, 2)], [(float) $order->delivery_fee, (float) $order->delivery_gst, (float) $order->total]);

        $this->flushSession()->actingAs($this->userWith(['FOOD' => Role::Administrator]))->post(route('company.switch'), ['company_id' => $this->food->id]);
        $this->post(route('sales.orders.dispatch.store', $order), ['location_id' => $this->location('WH')->id, 'quantities' => [$order->lines()->value('id') => 1]])->assertSessionHasNoErrors();
        $invoice = Invoice::query()->sole();
        $this->assertEquals((float) $order->total, (float) $invoice->total);
        $this->assertEquals(16, (float) $invoice->lines()->where('sku', 'DELIVERY')->value('total'));

        // Crediting the whole invoice gives back exactly what was charged.
        $this->post(route('sales.invoices.credit.store', $invoice), ['quantities' => $invoice->lines()->pluck('quantity', 'id')->all(), 'reason' => 'Returned'])->assertSessionHasNoErrors();
        $this->assertEquals(0, $invoice->fresh()->balance());

        $this->flushSession()->actingAs($this->account, 'customer');
        $this->postJson(route('store.api.quote'), $cart + ['deliveryMethod' => 'pickup'])->assertOk()->assertJsonPath('totals.shippingFee', 0);
    }

    public function test_staff_set_the_rules(): void
    {
        $this->flushSession()->actingAs($this->userWith(['FOOD' => Role::Administrator]))->post(route('company.switch'), ['company_id' => $this->food->id]);
        $rules = ['delivery_fee' => '20', 'free_delivery_km' => '30', 'free_delivery_min_qty' => '10', 'free_delivery_over' => '', 'free_delivery_match' => 'any', 'delivery_from_suburb' => 'Ryde', 'delivery_from_postcode' => '2112', 'pos_max_discount' => '10'];
        $this->put(route('settings.store.update'), $rules)->assertSessionHasNoErrors();
        $this->get(route('settings.store'))->assertOk()->assertSee('Free delivery within 30 km of Ryde or with 10 or more cartons');

        $this->put(route('settings.store.update'), ['delivery_from_postcode' => '1999'] + $rules)->assertSessionHasErrors('delivery_from_postcode');
        $this->put(route('settings.store.update'), ['free_delivery_match' => 'some'] + $rules)->assertSessionHasErrors('free_delivery_match');
    }
}
