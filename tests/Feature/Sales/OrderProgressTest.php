<?php

namespace Tests\Feature\Sales;

use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerAccount;
use App\Modules\Organization\Models\Company;
use App\Modules\Sales\Models\DeliveryNote;
use App\Modules\Sales\Models\SalesOrder;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

/** The steps a customer follows, from the order to the door. */
class OrderProgressTest extends TestCase
{
    use BuildsStock, BuildsTenants, RefreshDatabase;

    private Company $food;

    private ProductVariant $rice;

    private CustomerAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTenants();
        $this->food = $this->company('FOOD');
        $this->food->update(['gst_registered' => false]);
        $this->rice = $this->sku('FOOD', 'RICE', ['name' => 'Jasmine rice', 'type' => 'stock', 'active' => true], ['price' => 10]);
        $this->stockIn($this->rice, 'WH', 100, 6);

        $customer = Customer::query()->create(['type' => 'business', 'name' => 'Corner Cafe', 'email' => 'cafe@example.com']);
        $customer->profiles()->create(['company_id' => $this->food->id, 'code' => 'C00001', 'status' => 'active']);
        $this->account = CustomerAccount::query()->create(['company_id' => $this->food->id, 'customer_id' => $customer->id, 'name' => 'Sam', 'email' => 'cafe@example.com', 'password' => 'correct-horse-9', 'status' => 'active'])->fresh();

        $this->staff(Role::Administrator);
    }

    private function staff(Role $role): void
    {
        $this->actingAs($this->userWith(['FOOD' => $role]), 'web')->post(route('company.switch'), ['company_id' => $this->food->id]);
    }

    private function order(string $method = 'delivery'): SalesOrder
    {
        $this->post(route('sales.orders.store'), ['customer_id' => $this->account->customer_id, 'lines' => [['variant_id' => $this->rice->id, 'quantity' => 6]]])->assertSessionHasNoErrors();
        $order = SalesOrder::query()->latest('id')->firstOrFail();
        $order->update(['delivery_method' => $method]);

        return $order;
    }

    private function move(SalesOrder $order, string $step)
    {
        return $this->post(route('sales.orders.progress', $order), ['step' => $step]);
    }

    private function dispatchAll(SalesOrder $order, float $quantity = 6): DeliveryNote
    {
        $this->post(route('sales.orders.dispatch.store', $order), ['location_id' => $this->location('WH')->id, 'quantities' => [$order->lines()->value('id') => $quantity]])->assertSessionHasNoErrors();

        return DeliveryNote::query()->latest('id')->firstOrFail();
    }

    /** What the customer's own account shows for their newest order. */
    private function seen(): ?array
    {
        $progress = $this->actingAs($this->account, 'customer')->getJson(route('store.api.orders'))->assertOk()->json('orders.0.progress');
        // Staff carry on in the back office.
        $this->app['auth']->shouldUse('web');

        return $progress;
    }

    private function states(array $progress): array
    {
        return array_column($progress['steps'], 'state', 'key');
    }

    public function test_a_customer_follows_a_delivery_step_by_step(): void
    {
        $order = $this->order();
        $this->assertSame(['placed' => 'done', 'preparing' => 'current', 'making' => 'next', 'ready' => 'next', 'way' => 'next', 'done' => 'next'], $this->states($this->seen()));

        $this->move($order, 'making')->assertRedirect(route('sales.orders.show', $order));
        $packing = $this->seen();
        $this->assertSame(['making', 'packing', 'Packing'], [$packing['current'], $packing['scene'], $packing['label']]);
        $this->assertNotNull(collect($packing['steps'])->firstWhere('key', 'making')['at']);
        $this->assertNull(collect($packing['steps'])->firstWhere('key', 'ready')['at']);

        $this->move($order, 'ready');
        $this->assertSame('ready', $this->seen()['current']);
        $this->move($order, 'making');
        $this->assertSame('making', $this->seen()['current'], 'Pressed too early: staff can go back.');
        $this->move($order, 'ready');

        // The page starts at the place that has the goods, not at the first in the list.
        $this->get(route('sales.orders.dispatch', $order))->assertOk()->assertViewHas('location', fn ($l) => $l->is($this->location('WH')));
        $note = $this->dispatchAll($order);
        $this->assertSame(['way', 'Your order is on its way'], [$this->seen()['current'], $this->seen()['title']]);
        $this->move($order, 'preparing')->assertSessionHasErrors('order');

        $this->get(route('sales.orders.show', $order))->assertOk()->assertSee('Mark as delivered');
        $this->post(route('sales.deliveries.delivered', $note), ['from_order' => 1])->assertRedirect(route('sales.orders.show', $order));
        $arrived = $this->seen();
        $this->assertTrue($arrived['done']);
        $this->assertSame(['done'], array_values(array_unique($this->states($arrived))));
        $this->get(route('sales.orders.show', $order))->assertOk()->assertSee('Your order has arrived');
        $this->get(route('sales.orders.index'))->assertOk()->assertSee('Delivered');
    }

    public function test_a_kitchen_shows_cooking_and_a_pick_up_is_collected(): void
    {
        $this->put(route('settings.store.update'), ['free_delivery_match' => 'any', 'pos_max_discount' => 10, 'order_making' => 'frying'])->assertSessionHasErrors('order_making');
        $this->put(route('settings.store.update'), ['free_delivery_match' => 'any', 'pos_max_discount' => 10, 'order_making' => 'cooking'])->assertSessionHasNoErrors();

        $order = $this->order('pickup');
        $this->move($order, 'making');
        $this->assertSame(['cooking', 'Your order is being cooked'], [$this->seen()['scene'], $this->seen()['title']]);
        $this->assertSame(['Received', 'Preparing', 'Cooking', 'Ready to collect', 'Collected'], array_column($this->seen()['steps'], 'label'));

        $this->move($order, 'ready');
        $note = $this->dispatchAll($order);
        $this->assertSame('ready', $this->seen()['current'], 'Handed out by the warehouse, not collected yet.');
        $this->post(route('sales.deliveries.delivered', $note));
        $this->assertSame('Collected', $this->seen()['label']);
    }

    public function test_an_order_sent_in_parts_is_not_done_early(): void
    {
        $order = $this->order();
        $this->post(route('sales.deliveries.delivered', $this->dispatchAll($order, 2)));
        $this->assertSame(['way', 'Your order is arriving in parts'], [$this->seen()['current'], $this->seen()['title']]);

        $this->post(route('sales.deliveries.delivered', $this->dispatchAll($order, 4)));
        $this->assertTrue($this->seen()['done']);
    }

    public function test_changing_an_order_starts_the_packing_again_and_cancelled_orders_have_no_steps(): void
    {
        $order = $this->order();
        $this->move($order, 'ready');
        $this->put(route('sales.orders.update', $order), ['customer_id' => $order->customer_id, 'lines' => [['variant_id' => $this->rice->id, 'quantity' => 3]]])->assertSessionHasNoErrors();
        $this->assertSame('preparing', $this->seen()['current']);

        $this->post(route('sales.orders.cancel', $order));
        $this->assertNull($this->seen());
        $this->get(route('sales.orders.show', $order))->assertOk()->assertDontSee('Order progress');
    }

    public function test_the_order_waits_at_the_first_step_until_it_is_approved_or_paid(): void
    {
        $order = $this->order();
        $order->update(['pay_first' => true, 'payment_method' => 'prepaid']);
        $this->assertSame(['placed', 'Waiting for your payment'], [$this->seen()['current'], $this->seen()['title']]);

        $order->update(['pay_first' => false, 'status' => 'pending']);
        $this->assertSame(['placed', 'We’ve got your order'], [$this->seen()['current'], $this->seen()['title']]);
        $this->move($order, 'making')->assertSessionHasErrors('order');
    }

    public function test_the_picture_gets_photos_of_the_ordered_goods(): void
    {
        $photo = fn (ProductVariant $v, string $path) => $v->product->photos()->create(['path' => $path, 'sort' => 1]);
        $photo($this->rice, 'products/rice.jpg');
        $tea = $this->sku('FOOD', 'TEA', ['name' => 'Tea', 'type' => 'stock', 'active' => true], ['price' => 5]);
        $photo($tea, 'products/tea.jpg');
        $tea->forceFill(['photo_id' => $photo($tea, 'products/tea-green.jpg')->id])->save();
        $this->stockIn($tea, 'WH', 10, 2);
        $this->post(route('sales.orders.store'), ['customer_id' => $this->account->customer_id, 'lines' => [['variant_id' => $this->rice->id, 'quantity' => 1], ['variant_id' => $tea->id, 'quantity' => 2]]])->assertSessionHasNoErrors();

        // One of each first, the variant's own photo before the product's, then the second tea.
        $photos = $this->actingAs($this->account, 'customer')->getJson(route('store.api.orders'))->assertOk()->json('orders.0.photos');
        $this->assertSame(['rice.jpg', 'tea-green.jpg', 'tea-green.jpg'], array_map('basename', $photos));
        $this->app['auth']->shouldUse('web');
        $this->get(route('sales.orders.show', SalesOrder::query()->latest('id')->first()))->assertOk()->assertSee('tea-green.jpg');
    }

    public function test_only_people_who_send_goods_move_an_order(): void
    {
        $order = $this->order();
        $this->move($order, 'way')->assertSessionHasErrors('step');
        $this->staff(Role::Finance);
        $this->move($order, 'making')->assertForbidden();
    }
}
