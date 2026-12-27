<?php

namespace Tests\Feature\Sales;

use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerAccount;
use App\Modules\Customers\Models\CustomerAddress;
use App\Modules\Sales\Models\DeliveryNote;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\PriceBreak;
use App\Modules\Sales\Models\SalesOrder;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

/**
 * One web order delivered to several people: each item, or part of its quantity, goes to its own address.
 */
class MultiAddressTest extends TestCase
{
    use BuildsStock, BuildsTenants, RefreshDatabase;

    private const KIM = ['recipient' => 'Kim Ng', 'phone' => '0400 222 333', 'email' => 'kim@example.test', 'address' => '9 Other St', 'suburb' => 'Ryde', 'state' => 'NSW', 'postcode' => '2112', 'instructions' => 'Side gate'];

    private ProductVariant $a;

    private ProductVariant $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTenants();
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function shops(): array
    {
        return ['ANA Food' => ['FOOD', 'store'], 'ANA Furniture' => ['FURN', 'furniture'], 'ANA Shop' => ['SHOP', 'grocery']];
    }

    /** Two products at $10 and $20 incl. GST, $11 delivery, and a signed-in customer with one saved address. */
    private function open(string $code, array $company = []): CustomerAccount
    {
        $c = $this->company($code);
        $c->update($company + ['gst_registered' => true, 'prices_include_gst' => true, 'delivery_fee' => 11, 'free_delivery_over' => null]);
        $gst = $c->taxCodes()->where('rate', 10)->value('id');
        $this->a = $this->sku($code, 'A', ['name' => 'Product A', 'type' => 'stock', 'active' => true, 'tax_code_id' => $gst], ['price' => 10]);
        $this->b = $this->sku($code, 'B', ['name' => 'Product B', 'type' => 'stock', 'active' => true, 'tax_code_id' => $gst], ['price' => 20]);
        $this->stockIn($this->a, 'WH', 50, 2);
        $this->stockIn($this->b, 'WH', 50, 4);

        $customer = Customer::query()->create(['type' => 'individual', 'name' => 'Sam Lee', 'email' => 'sam@example.test', 'phone' => '0400 111 222']);
        $customer->profiles()->create(['company_id' => $c->id, 'code' => 'C1', 'status' => 'active']);
        $customer->addresses()->create(['company_id' => $c->id, 'label' => 'Home', 'recipient' => 'Sam Lee', 'address_line' => '1 High St', 'suburb' => 'Parramatta', 'state' => 'NSW', 'postcode' => '2150', 'is_default' => true]);
        $account = CustomerAccount::query()->create(['company_id' => $c->id, 'customer_id' => $customer->id, 'name' => 'Sam', 'email' => 'sam@example.test', 'password' => 'correct-horse-9', 'status' => 'active'])->fresh();
        $this->actingAs($account, 'customer');

        return $account;
    }

    private function item(ProductVariant $variant, float $quantity, int $destination): array
    {
        return ['productId' => $variant->id, 'unit' => 'pack', 'quantity' => $quantity, 'destination' => $destination];
    }

    private function checkout(array $items, array $destinations): array
    {
        return ['items' => $items, 'destinations' => $destinations, 'deliveryMethod' => 'delivery', 'paymentMethod' => $this->a->company->code === 'FOOD' ? 'pay_now' : 'bank_transfer', 'phone' => '0400 111 222'];
    }

    private function home(CustomerAccount $account): array
    {
        return ['addressId' => CustomerAddress::query()->where('customer_id', $account->customer_id)->value('id')];
    }

    #[DataProvider('shops')]
    public function test_each_product_goes_to_its_own_recipient(string $code, string $shop): void
    {
        $account = $this->open($code);
        $items = [$this->item($this->a, 2, 0), $this->item($this->b, 1, 1)];

        // Two deliveries, two fees of $11 incl. GST.
        $this->postJson(route("{$shop}.api.quote"), ['items' => $items, 'deliveryMethod' => 'delivery'])->assertOk()
            ->assertJsonPath('totals.grandTotal', 62)->assertJsonPath('totals.shippingFee', 22)->assertJsonPath('totals.shippingGst', 2)
            ->assertJsonPath('deliveries.1.destination', 1)->assertJsonPath('deliveries.1.fee', 11);

        $this->postJson(route("{$shop}.api.checkout"), $this->checkout($items, [$this->home($account), self::KIM]))->assertOk()
            ->assertJsonPath('order.destinations.0.recipient', 'Sam Lee')->assertJsonPath('order.destinations.0.phone', '0400 111 222')
            ->assertJsonPath('order.destinations.1.recipient', 'Kim Ng')->assertJsonPath('order.destinations.1.email', 'kim@example.test');

        $order = SalesOrder::query()->with(['lines', 'destinations'])->sole();
        $this->assertSame($this->company($code)->id, $order->company_id);
        $this->assertEquals(62, (float) $order->total);
        $this->assertSame('2 addresses: Parramatta NSW 2150; Ryde NSW 2112', $order->delivery_address);
        [$home, $kim] = $order->destinations->all();
        $this->assertSame([$home->id, $kim->id], $order->lines->pluck('destination_id')->all());
        $this->assertSame(['9 Other St, Ryde NSW 2112', 'Side gate'], [$kim->oneLine(), $kim->instructions]);

        $this->getJson(route("{$shop}.api.orders"))->assertOk()->assertJsonPath('orders.0.destinations.1.line', '9 Other St, Ryde NSW 2112')
            ->assertJsonPath('orders.0.items.1.destinationId', $kim->id)
            ->assertJsonPath('orders.0.items.1.lineTotal', $code === 'FOOD' ? 18.18 : 20);
    }

    public function test_a_split_quantity_keeps_its_volume_price_and_free_delivery_is_per_address(): void
    {
        $account = $this->open('FURN', ['free_delivery_over' => 30]);
        PriceBreak::query()->create(['company_id' => $this->a->company_id, 'variant_id' => $this->a->id, 'min_quantity' => 10, 'price' => 8, 'unit_id' => $this->a->product->units()->value('id')]);

        // 10 in all earns the $8 price on both lines. $64 to one address is free (over $30), $16 to the other isn't.
        $quote = $this->postJson(route('furniture.api.quote'), ['items' => [$this->item($this->a, 8, 0), $this->item($this->a, 2, 1)], 'deliveryMethod' => 'delivery'])->assertOk();
        $this->assertEquals([8, 8], array_column($quote->json('lines'), 'unitPrice'));
        $this->assertEquals([0, 11], array_column($quote->json('deliveries'), 'fee'));
        $quote->assertJsonPath('totals.grandTotal', 91);

        $this->postJson(route('furniture.api.checkout'), $this->checkout([$this->item($this->a, 8, 0), $this->item($this->a, 2, 1)], [$this->home($account), self::KIM]))->assertOk();
        $this->assertEquals([8, 2], SalesOrder::query()->sole()->lines->map(fn ($l) => (float) $l->quantity)->all());
    }

    public function test_every_item_needs_an_address_and_every_address_an_item(): void
    {
        $account = $this->open('SHOP');
        $post = fn (array $items, array $to) => $this->postJson(route('grocery.api.checkout'), $this->checkout($items, $to));

        $post([$this->item($this->a, 1, 1)], [$this->home($account)])->assertJsonValidationErrors('destinations');
        $post([$this->item($this->a, 1, 0)], [$this->home($account), self::KIM])->assertJsonValidationErrors('destinations.1.items');
        $post([$this->item($this->a, 1, 0)], [['recipient' => 'Kim', 'email' => 'nope', 'phone' => 'x', 'postcode' => '21']])
            ->assertJsonValidationErrors(['destinations.0.phone', 'destinations.0.email', 'destinations.0.address', 'destinations.0.suburb', 'destinations.0.state', 'destinations.0.postcode']);
        $post([$this->item($this->a, 40, 0), $this->item($this->a, 5, 25)], [self::KIM])->assertJsonValidationErrors('items.1.destination');
        $this->assertSame(0, SalesOrder::query()->count());

        // Picking up ignores addresses.
        $this->postJson(route('grocery.api.checkout'), ['deliveryMethod' => 'pickup'] + $this->checkout([$this->item($this->a, 1, 0)], []))->assertOk();
        $this->assertSame(0, SalesOrder::query()->sole()->destinations()->count());
    }

    public function test_repricing_the_basket_does_not_use_up_the_checkout_limit(): void
    {
        $this->open('SHOP');
        $items = [$this->item($this->a, 1, 0)];
        for ($i = 0; $i < 25; $i++) {
            $this->postJson(route('grocery.api.quote'), ['items' => $items, 'deliveryMethod' => 'delivery'])->assertOk();
        }
        $this->postJson(route('grocery.api.checkout'), $this->checkout($items, [self::KIM]))->assertOk();
    }

    public function test_a_new_recipient_is_saved_once_when_asked(): void
    {
        $account = $this->open('SHOP');
        foreach ([true, true, false] as $save) {
            $this->postJson(route('grocery.api.checkout'), $this->checkout([$this->item($this->a, 1, 0)], [['save' => $save] + self::KIM]))->assertOk();
        }
        $saved = $this->getJson(route('grocery.api.session'))->json('customer.addresses');
        $this->assertSame(['Sam Lee', 'Kim Ng'], array_column($saved, 'recipient'));
        $this->assertSame('kim@example.test', $saved[1]['email']);
        $this->assertFalse($saved[1]['default']);
    }

    public function test_checkout_offers_addresses_of_earlier_orders_that_are_not_saved(): void
    {
        $account = $this->open('SHOP');
        $lee = ['recipient' => 'Lee Ma', 'address' => '4 New St'] + self::KIM;
        $recent = fn () => $this->getJson(route('grocery.api.session'))->json('customer.recentAddresses');
        $this->assertSame([], $recent());

        foreach ([[$this->home($account), self::KIM], [self::KIM, $lee], [$this->home($account), self::KIM]] as $to) {
            $this->postJson(route('grocery.api.checkout'), $this->checkout([$this->item($this->a, 1, 0), $this->item($this->b, 1, 1)], $to))->assertOk();
        }
        $this->assertSame(['Kim Ng', 'Lee Ma'], array_column($recent(), 'recipient'), 'Latest first, once each, without the saved address.');
        $this->assertEquals(['own' => false] + self::KIM, $recent()[0]);

        $this->postJson(route('grocery.api.checkout'), $this->checkout([$this->item($this->a, 1, 0)], [['save' => true] + self::KIM]))->assertOk();
        $this->actingAs($account->fresh(), 'customer');
        $this->assertSame(['Lee Ma'], array_column($recent(), 'recipient'));

        $other = Customer::query()->create(['type' => 'individual', 'name' => 'Ana Roe', 'phone' => '0400 555 555']);
        $other->profiles()->create(['company_id' => $account->company_id, 'code' => 'C2', 'status' => 'active']);
        $this->flushSession()->actingAs(CustomerAccount::query()->create(['company_id' => $account->company_id, 'customer_id' => $other->id, 'name' => 'Ana', 'email' => 'ana@example.test', 'password' => 'correct-horse-9', 'status' => 'active'])->fresh(), 'customer');
        $this->assertSame([], $recent(), 'Nobody sees another customer’s addresses.');
    }

    /** @param  array{0: string, 1: string}  $shop */
    #[DataProvider('shops')]
    public function test_the_accounts_own_address_is_the_default_and_a_friends_is_not(string $code, string $routes): void
    {
        $account = $this->open($code);
        CustomerAddress::query()->where('customer_id', $account->customer_id)->delete();
        $me = ['recipient' => ' sam LEE ', 'address' => '4 New St'] + self::KIM;
        $customer = function () use ($account, $routes) {
            $this->actingAs($account->fresh(), 'customer');

            return $this->getJson(route("{$routes}.api.session"))->assertOk()->json('customer');
        };
        $order = fn (array $to) => $this->postJson(route("{$routes}.api.checkout"), $this->checkout([$this->item($this->a, 1, 0)], [$to]))->assertOk();
        $defaults = fn () => array_column(array_filter($customer()['addresses'], fn ($a) => $a['default']), 'id');

        // A friend's address first: kept, but not where the next order goes.
        $order(['save' => true] + self::KIM);
        $kim = $customer()['addresses'][0];
        $this->assertSame([false, false], [$kim['default'], $kim['own']]);

        $order($me);
        $this->assertSame([true], array_column($customer()['recentAddresses'], 'own'));
        $order(['save' => true] + $me);
        $mine = $customer()['addresses'][0];
        $this->assertSame([true, true, '4 New St, Ryde NSW 2112'], [$mine['default'], $mine['own'], $mine['line']]);

        // The customer decides otherwise.
        $this->putJson(route("{$routes}.api.account.addresses.default", $kim['id']))->assertOk();
        $this->assertSame([$kim['id']], $defaults());

        $stranger = Customer::query()->create(['type' => 'individual', 'name' => 'Ana Roe'])->addresses()->create(['company_id' => $account->company_id, 'address_line' => '1 Far St', 'suburb' => 'Ryde', 'state' => 'NSW', 'postcode' => '2112', 'is_default' => false]);
        $this->putJson(route("{$routes}.api.account.addresses.default", $stranger->id))->assertNotFound();
        $this->assertSame([[$kim['id']], false], [$defaults(), $stranger->fresh()->is_default]);
    }

    public function test_staff_dispatch_each_address_on_its_own_with_its_own_invoice(): void
    {
        $account = $this->open('FOOD');
        $this->postJson(route('store.api.checkout'), $this->checkout([$this->item($this->a, 2, 0), $this->item($this->b, 1, 1)], [$this->home($account), self::KIM]))->assertOk();
        $order = SalesOrder::query()->with(['lines', 'destinations'])->sole();
        [$lineA, $lineB] = $order->lines->all();
        [$home, $kim] = $order->destinations->all();

        $this->flushSession()->actingAs($this->userWith(['FOOD' => Role::Warehouse]))->post(route('company.switch'), ['company_id' => $order->company_id]);
        $wh = $this->location('WH')->id;

        $this->get(route('sales.orders.show', $order))->assertOk()->assertSee('Kim Ng')->assertSee('kim@example.test')->assertSee('Side gate');
        $this->get(route('sales.orders.pdf', $order))->assertOk();
        $this->get(route('sales.orders.dispatch', $order))->assertOk()->assertSee("quantities[{$lineA->id}]", false)->assertDontSee("quantities[{$lineB->id}]", false);
        $this->get(route('sales.orders.dispatch', [$order, 'destination' => $kim->id]))->assertOk()->assertSee("quantities[{$lineB->id}]", false)->assertDontSee("quantities[{$lineA->id}]", false);

        $this->post(route('sales.orders.dispatch.store', $order), ['location_id' => $wh, 'quantities' => [$lineA->id => 1, $lineB->id => 1]])->assertSessionHasErrors('quantities');
        $this->assertSame(0, DeliveryNote::query()->count());

        $this->post(route('sales.orders.dispatch.store', $order), ['location_id' => $wh, 'quantities' => [$lineB->id => 1]])->assertSessionHas('status', fn ($s) => str_contains($s, '1 more address is still waiting'));
        $note = DeliveryNote::query()->sole();
        $this->assertSame([$kim->id, 'Kim Ng · 9 Other St, Ryde NSW 2112'], [$note->destination_id, $note->delivery_address]);
        $this->assertStringContainsString('0400 222 333', view('sales.deliveries.pdf', ['note' => $note, 'company' => $this->company('FOOD')])->render());
        $this->get(route('sales.deliveries.show', $note))->assertOk()->assertSee('0400 222 333');

        // The other address in two parts: its delivery fee is charged once.
        foreach ([1, 1] as $quantity) {
            $this->post(route('sales.orders.dispatch.store', $order), ['location_id' => $wh, 'quantities' => [$lineA->id => $quantity]])->assertSessionHasNoErrors();
        }
        $this->assertEquals([31, 21, 10], Invoice::query()->orderBy('id')->pluck('total')->map(fn ($t) => (float) $t)->all());
        $this->assertSame('completed', $order->fresh()->status);
        $this->assertEquals((float) $order->total, (float) Invoice::query()->sum('total'));
    }

    public function test_changing_the_order_keeps_and_corrects_its_addresses(): void
    {
        $account = $this->open('FOOD');
        $this->postJson(route('store.api.checkout'), $this->checkout([$this->item($this->a, 2, 0), $this->item($this->b, 1, 1)], [$this->home($account), self::KIM]))->assertOk();
        $order = SalesOrder::query()->sole();

        $this->flushSession()->actingAs($this->userWith(['FOOD' => Role::Sales]))->post(route('company.switch'), ['company_id' => $order->company_id]);
        $this->get(route('sales.orders.edit', $order))->assertOk()->assertSee('Kim Ng');

        $to = fn (string $recipient, string $street) => ['recipient' => $recipient, 'phone' => '0400 999 999', 'email' => '', 'address_line' => $street, 'suburb' => 'Ryde', 'state' => 'NSW', 'postcode' => '2112', 'instructions' => ''];
        $data = ['customer_id' => $order->customer_id, 'lines' => [
            ['variant_id' => $this->a->id, 'quantity' => 1, 'destination' => 0], ['variant_id' => $this->a->id, 'quantity' => 1, 'destination' => 1], ['variant_id' => $this->b->id, 'quantity' => 1, 'destination' => 1],
        ]];

        $this->put(route('sales.orders.update', $order), $data)->assertSessionHasErrors('destinations');
        $this->put(route('sales.orders.update', $order), $data + ['destinations' => [$to('Sam Lee', '1 High St'), $to('Kim Ng', '11 Other St'), $to('Nobody', '5 Unused St')]])->assertSessionHasNoErrors();

        $order = $order->fresh(['lines', 'destinations']);
        $this->assertSame(['1 High St', '11 Other St'], $order->destinations->pluck('address_line')->all(), 'An address without items isn’t kept.');
        $this->assertSame([1, 2], $order->destinations->map(fn ($d) => $order->lines->where('destination_id', $d->id)->count())->all());
        $this->assertEquals(62, (float) $order->total);
    }
}
