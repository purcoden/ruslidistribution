<?php

namespace Tests\Feature\Sales;

use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerAccount;
use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Organization\Models\Company;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Support\Points;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

/** Points: given for registering, spent as a discount, given back when an order is off. */
class PointsTest extends TestCase
{
    use BuildsStock, BuildsTenants, RefreshDatabase;

    private Company $food;

    private ProductVariant $rice;

    private ProductVariant $soap;

    private CustomerProfile $profile;

    private CustomerAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTenants();
        $this->food = $this->company('FOOD');
        // 20 points are $1; at least 100 at once; at most half the goods.
        $this->food->update(['gst_registered' => true, 'prices_include_gst' => false, 'points_signup' => 100, 'points_per_dollar' => 20, 'points_min_redeem' => 100, 'points_max_percent' => 50]);
        $gst = $this->food->taxCodes()->where('rate', 10)->value('id');
        $free = $this->food->taxCodes()->where('rate', 0)->value('id');
        $this->rice = $this->sku('FOOD', 'RICE', ['name' => 'Rice', 'type' => 'stock', 'active' => true, 'web_visible' => true, 'tax_code_id' => $free], ['price' => 10]);
        $this->soap = $this->sku('FOOD', 'SOAP', ['name' => 'Soap', 'type' => 'stock', 'active' => true, 'web_visible' => true, 'tax_code_id' => $gst], ['price' => 10]);
        $this->stockIn($this->rice, 'WH', 100, 1);
        $this->stockIn($this->soap, 'WH', 100, 1);

        $customer = Customer::query()->create(['type' => 'business', 'name' => 'Corner Cafe', 'email' => 'cafe@example.test', 'phone' => '0400 000 000']);
        $this->profile = $customer->profiles()->create(['company_id' => $this->food->id, 'code' => 'C1', 'status' => 'active'])->fresh();
        $this->account = CustomerAccount::query()->create(['company_id' => $this->food->id, 'customer_id' => $customer->id, 'name' => 'Sam', 'email' => 'cafe@example.test', 'password' => 'correct-horse-9', 'status' => 'active'])->fresh();
    }

    private function asCustomer(): void
    {
        $this->flushSession()->actingAs($this->account->fresh(), 'customer');
    }

    private function asStaff(Role $role = Role::Administrator): void
    {
        $this->flushSession()->actingAs($this->userWith(['FOOD' => $role]))->post(route('company.switch'), ['company_id' => $this->food->id]);
    }

    private function give(int $points): void
    {
        $this->asStaff();
        $this->post(route('customers.points.store', $this->profile->customer_id), ['points' => $points, 'note' => 'Test'])->assertSessionHasNoErrors();
    }

    /** 3 rice (GST-free) and 3 soap: $60 before GST, $63 with it. */
    private function cart(?int $points = null): array
    {
        return ['items' => [['productId' => $this->rice->id, 'unit' => 'pack', 'quantity' => 3], ['productId' => $this->soap->id, 'unit' => 'pack', 'quantity' => 3]], 'deliveryMethod' => 'pickup', 'paymentMethod' => 'pay_now', 'points' => $points];
    }

    public function test_registering_gives_points_on_every_shop_that_has_them(): void
    {
        $trade = ['storeName' => 'Pantry', 'name' => 'Jo', 'email' => 'jo@example.test', 'phone' => '0400 333 444', 'address' => '1 High St', 'suburb' => 'Ryde', 'state' => 'NSW', 'postcode' => '2112', 'password' => 'correct-horse-9', 'password_confirmation' => 'correct-horse-9'];
        $this->getJson(route('store.api.session'))->assertJsonPath('shop.points.signup', 100)->assertJsonPath('shop.points.signupWorth', 5);
        $message = $this->postJson(route('store.api.register'), $trade)->assertOk()->json('message');
        $this->assertStringContainsString('100 welcome points', $message);
        $this->assertSame(100, Points::balance(CustomerProfile::query()->latest('id')->first()));

        // ANA Shop has no points until staff set them.
        $shopper = ['name' => 'Lee', 'email' => 'lee@example.test', 'phone' => '0400 555 666', 'password' => 'correct-horse-9', 'password_confirmation' => 'correct-horse-9'];
        $this->postJson(route('grocery.api.register'), $shopper)->assertOk();
        $this->assertSame(0, Points::balance(CustomerProfile::query()->latest('id')->first()));
        $this->getJson(route('grocery.api.session'))->assertJsonPath('shop.points', null)->assertJsonPath('customer.points', null);
    }

    public function test_points_take_money_off_the_goods_before_gst(): void
    {
        $this->give(500);
        $this->asCustomer();
        $this->getJson(route('store.api.session'))->assertJsonPath('customer.points.balance', 500)->assertJsonPath('customer.points.worth', 25);

        // $5 off $60, half on each line: GST falls to 10% of $27.50.
        $this->postJson(route('store.api.quote'), $this->cart(100))->assertOk()
            ->assertJsonPath('points.usable', 500)->assertJsonPath('points.used', 100)->assertJsonPath('totals.subtotal', 60)
            ->assertJsonPath('totals.pointsAmount', 5)->assertJsonPath('totals.ppnAmount', 2.75)->assertJsonPath('totals.grandTotal', 57.75);

        $this->postJson(route('store.api.checkout'), $this->cart(100))->assertOk()->assertJsonPath('order.pointsUsed', 100)->assertJsonPath('order.subtotal', 60)
            ->assertJsonPath('order.items.0.lineTotal', 30)->assertJsonPath('order.grandTotal', 57.75);
        $this->getJson(route('store.api.session'))->assertJsonPath('customer.points.balance', 400)->assertJsonPath('customer.points.history.0.points', -100);
    }

    public function test_limits_on_how_many_points_an_order_can_use(): void
    {
        $this->give(99);
        $this->asCustomer();
        $this->postJson(route('store.api.quote'), $this->cart(99))->assertJsonPath('points.usable', 0)->assertJsonPath('totals.pointsAmount', 0);
        $this->postJson(route('store.api.checkout'), $this->cart(99))->assertJsonValidationErrors('points');

        // Half of $60 is $30: 600 points, however many the customer has.
        $this->give(901);
        $this->asCustomer();
        $this->postJson(route('store.api.quote'), $this->cart(1000))->assertJsonPath('points.usable', 600)->assertJsonPath('points.used', 600)->assertJsonPath('totals.pointsAmount', 30);
        $this->postJson(route('store.api.checkout'), $this->cart(1000))->assertJsonValidationErrors('points');
        $this->assertSame(1000, Points::balance($this->profile));

        // Spent points can't be spent again.
        $this->postJson(route('store.api.checkout'), $this->cart(600))->assertOk();
        $this->postJson(route('store.api.checkout'), $this->cart(600))->assertJsonValidationErrors('points');
        $this->assertSame(400, Points::balance($this->profile));
    }

    public function test_invoices_of_part_deliveries_add_up_to_the_order(): void
    {
        $this->give(500);
        $this->asCustomer();
        $this->postJson(route('store.api.checkout'), $this->cart(133))->assertOk();
        $order = SalesOrder::query()->with('lines')->sole();
        $this->assertEquals(6.65, (float) $order->points_discount);
        $this->assertEquals(6.65, (float) $order->lines->sum('points_discount'));

        $this->asStaff();
        foreach ([1, 2] as $quantity) {
            $this->post(route('sales.orders.dispatch.store', $order), ['location_id' => $this->location('WH')->id, 'quantities' => $order->lines->mapWithKeys(fn ($l) => [$l->id => $quantity])->all()])->assertSessionHasNoErrors();
        }
        $invoices = Invoice::query()->with('lines')->get();
        $this->assertCount(2, $invoices);
        $this->assertEquals(6.65, round($invoices->sum(fn ($i) => $i->lines->sum('points_discount')), 2));
        $this->assertEqualsWithDelta((float) $order->total, $invoices->sum('total'), 0.011);
        $this->get(route('sales.orders.show', $order))->assertOk()->assertSee('133 points');
        $this->get(route('sales.invoices.show', $invoices[0]))->assertOk()->assertSee('with points');

        $last = $invoices[1];
        $this->post(route('sales.invoices.credit.store', $last), ['quantities' => $last->lines->mapWithKeys(fn ($l) => [$l->id => 1])->all()])->assertSessionHasNoErrors();
        $this->post(route('sales.invoices.credit.store', $last), ['quantities' => $last->lines->mapWithKeys(fn ($l) => [$l->id => 1])->all()])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(0, $last->fresh()->balance(), 0.011);
    }

    public function test_cancelling_gives_points_back_and_changing_an_order_keeps_them(): void
    {
        $this->give(600);
        $this->asCustomer();
        $this->postJson(route('store.api.checkout'), $this->cart(600))->assertOk();
        $order = SalesOrder::query()->with('lines')->sole();
        $this->assertSame(0, Points::balance($this->profile));

        // Staff take the soap off: half of $30 is all the points can pay now, the rest goes back.
        $this->asStaff();
        $this->put(route('sales.orders.update', $order), ['customer_id' => $order->customer_id, 'lines' => [['variant_id' => $this->rice->id, 'unit_id' => $order->lines[0]->unit_id, 'quantity' => 3]]])->assertSessionHasNoErrors();
        $this->assertSame([300, 15.0, 300], [$order->fresh()->points_used, (float) $order->fresh()->total, Points::balance($this->profile)]);

        $this->post(route('sales.orders.cancel', $order))->assertSessionHasNoErrors();
        $this->assertSame(600, Points::balance($this->profile));
    }

    public function test_staff_set_the_points_and_change_a_balance_with_a_reason(): void
    {
        $this->give(50);
        $url = route('customers.points.store', $this->profile->customer_id);
        $this->post($url, ['points' => -51, 'note' => 'Too many'])->assertSessionHasErrors('points');
        $this->post($url, ['points' => 10])->assertSessionHasErrors('note');
        $this->get(route('customers.show', $this->profile->customer_id))->assertOk()->assertSee('Give points');

        $this->put(route('settings.store.points'), ['points_signup' => 200, 'points_earn' => 1.5, 'points_per_dollar' => '', 'points_min_redeem' => 0, 'points_max_percent' => 100])->assertSessionHasNoErrors();
        $this->assertFalse(Points::enabled($this->food->fresh()));

        $this->asStaff(Role::Cashier);
        $this->post($url, ['points' => 5, 'note' => 'x'])->assertForbidden();
        $this->put(route('settings.store.points'), [])->assertForbidden();
    }
}
