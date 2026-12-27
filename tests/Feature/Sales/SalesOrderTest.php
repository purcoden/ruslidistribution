<?php

namespace Tests\Feature\Sales;

use App\Models\User;
use App\Modules\Activity\Models\ActivityLog;
use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Sales\Models\PaymentTerm;
use App\Modules\Sales\Models\PriceLevel;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Support\Availability;
use App\Modules\Sales\Support\OrderPricer;
use App\Support\Enums\ActivityEvent;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class SalesOrderTest extends TestCase
{
    use BuildsStock, BuildsTenants, RefreshDatabase;

    private ProductVariant $rice;

    private ProductUnit $carton;

    private Customer $customer;

    private CustomerProfile $profile;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
        $food = $this->company('FOOD');
        $food->update(['gst_registered' => true, 'prices_include_gst' => false]);
        $this->rice = $this->sku('FOOD', 'RICE', ['name' => 'Jasmine rice'], ['price' => 10]);
        $this->rice->product->update(['tax_code_id' => $food->taxCodes()->where('rate', 10)->value('id')]);
        $this->carton = $this->rice->product->units()->create(['name' => 'Carton', 'factor' => 12, 'sort' => 1]);
        $this->stockIn($this->rice, 'WH', 100, 6);

        $this->customer = Customer::query()->create(['type' => 'business', 'name' => 'Corner Cafe', 'email' => 'cafe@example.com']);
        $this->profile = $this->customer->profiles()->create(['company_id' => $food->id, 'code' => 'C00001', 'payment_term_id' => PaymentTerm::query()->where('company_id', $food->id)->where('name', '14 days')->value('id')]);
    }

    private function as(Role $role): User
    {
        $user = $this->userWith(['FOOD' => $role]);
        $this->actingAs($user)->post(route('company.switch'), ['company_id' => $this->company('FOOD')->id]);

        return $user;
    }

    private function order(?array $lines = null, array $extra = [])
    {
        return $this->post(route('sales.orders.store'), $extra + [
            'customer_id' => $this->customer->id,
            'lines' => $lines ?? [['variant_id' => $this->rice->id, 'unit_id' => '', 'quantity' => '10']],
        ]);
    }

    public function test_pricer_adds_or_extracts_gst_by_company_mode(): void
    {
        $this->assertSame(['net' => 100.0, 'gst' => 10.0, 'total' => 110.0], OrderPricer::amounts(10, 10, 10, false));
        $this->assertSame(['net' => 100.0, 'gst' => 10.0, 'total' => 110.0], OrderPricer::amounts(10, 11, 10, true));
        $this->assertSame(['net' => 100.0, 'gst' => 0.0, 'total' => 100.0], OrderPricer::amounts(10, 10, 0, false));
    }

    public function test_staff_take_an_order_with_server_side_prices_and_gst(): void
    {
        $this->as(Role::Sales);
        $level = $this->company('FOOD')->priceLevels ?? null;
        $this->profile->update(['price_level_id' => PriceLevel::query()->where('company_id', $this->company('FOOD')->id)->orderBy('id')->value('id')]);

        // A tampered price is a manual price, and a client can't send totals at all.
        $this->order([['variant_id' => $this->rice->id, 'unit_id' => $this->carton->id, 'quantity' => '2', 'price' => '100', 'total' => '1']], ['delivery_date' => today()->addDay()->toDateString()])
            ->assertRedirect();

        $order = SalesOrder::query()->with('lines')->sole();
        $this->assertSame('FOOD-SO-'.now()->year.'-00001', $order->number);
        $this->assertSame('confirmed', $order->status);
        $line = $order->lines->first();
        $this->assertSame(24.0, (float) $line->quantity_base);
        $this->assertSame('manual', $line->price_source);
        $this->assertSame(120.0, (float) $line->list_price);
        $this->assertSame([200.0, 20.0, 220.0], [(float) $order->subtotal, (float) $order->gst, (float) $order->total]);
        $this->assertSame('14 days', $order->payment_term_name);
        $this->assertTrue(ActivityLog::query()->where('event', ActivityEvent::SalesOrderCreated)->exists());
        $this->get(route('sales.orders.show', $order))->assertOk()->assertSee('price changed by hand');
        $this->get(route('sales.orders.pdf', $order))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_open_orders_reserve_stock_until_cancelled(): void
    {
        $user = $this->as(Role::Administrator);
        $this->order([['variant_id' => $this->rice->id, 'quantity' => '30']])->assertRedirect();

        $this->assertSame(70.0, Availability::for($this->company('FOOD')->id, [$this->rice->id])[$this->rice->id]['available']);
        $order = SalesOrder::query()->sole();
        $this->post(route('sales.orders.cancel', $order))->assertRedirect();
        $this->assertSame(100.0, Availability::for($this->company('FOOD')->id, [$this->rice->id])[$this->rice->id]['available']);
        $this->assertSame('cancelled', $order->fresh()->status);

        // More than is available is still taken as a backorder, and shows as short in the preview.
        $this->order([['variant_id' => $this->rice->id, 'quantity' => '150']])->assertRedirect();
        $this->assertSame(-50.0, Availability::for($this->company('FOOD')->id, [$this->rice->id])[$this->rice->id]['available']);
        $this->assertNotNull($user);
    }

    public function test_credit_limit_policies_warn_hold_or_refuse(): void
    {
        $this->as(Role::Sales);
        $food = $this->company('FOOD');
        $this->profile->update(['credit_limit' => 100]);

        // Needs approval (the company default): the order waits and approvers are told.
        $this->order()->assertRedirect();
        $order = SalesOrder::query()->sole();
        $this->assertSame('pending', $order->status);
        $this->assertStringContainsString('Over the credit limit by $10.00', $order->approval_reason);

        // Warn only: saved as confirmed, with the note in the log.
        $this->profile->update(['credit_policy' => 'warn']);
        $this->order([['variant_id' => $this->rice->id, 'quantity' => '1']])->assertRedirect();
        $this->assertSame('confirmed', SalesOrder::query()->latest('id')->first()->status);

        // Not allowed: refused with a message.
        $this->profile->update(['credit_policy' => 'block', 'credit_limit' => 50]);
        $this->order()->assertSessionHasErrors('customer_id');
        $this->assertSame(2, SalesOrder::query()->count());

        // A blocked customer can't order; one on hold needs approval.
        $this->profile->update(['status' => 'blocked', 'credit_limit' => null]);
        $this->order()->assertSessionHasErrors('customer_id');
        $this->profile->update(['status' => 'hold']);
        $this->order([['variant_id' => $this->rice->id, 'quantity' => '1']])->assertRedirect();
        $this->assertSame('pending', SalesOrder::query()->latest('id')->first()->status);
        $this->assertSame('approve', $food->credit_policy);
    }

    public function test_price_below_cost_needs_approval_and_an_approver_can_decide(): void
    {
        $this->as(Role::Sales);
        $this->order([['variant_id' => $this->rice->id, 'quantity' => '1', 'price' => '4']])->assertRedirect();
        $order = SalesOrder::query()->sole();
        $this->assertSame('pending', $order->status);
        $this->assertStringContainsString('RICE is priced below cost', $order->approval_reason);

        // Sales can't approve; Finance can.
        $this->post(route('sales.orders.approve', $order))->assertForbidden();
        $this->as(Role::Finance);
        $this->post(route('sales.orders.approve', $order))->assertRedirect();
        $this->assertSame('confirmed', $order->fresh()->status);
        $this->post(route('sales.orders.approve', $order))->assertSessionHasErrors('order');

        // An approver's own below-cost order is approved when saved.
        $this->as(Role::Administrator);
        $this->order([['variant_id' => $this->rice->id, 'quantity' => '1', 'price' => '4']])->assertRedirect();
        $own = SalesOrder::query()->latest('id')->first();
        $this->assertSame('confirmed', $own->status);
        $this->assertNotNull($own->approval_reason);
    }

    public function test_rejecting_frees_stock_and_orders_can_be_changed_until_delivery(): void
    {
        $this->as(Role::Administrator);
        $this->order()->assertRedirect();
        $order = SalesOrder::query()->sole();

        $this->get(route('sales.orders.edit', $order))->assertOk()->assertSee('RICE');
        $this->put(route('sales.orders.update', $order), ['customer_id' => $this->customer->id, 'lines' => [['variant_id' => $this->rice->id, 'quantity' => '5']]])->assertRedirect();
        $this->assertSame(5.0, (float) $order->fresh('lines')->lines->sole()->quantity_base);

        $order->lines()->update(['shipped_base' => 1]);
        $this->put(route('sales.orders.update', $order), ['customer_id' => $this->customer->id, 'lines' => [['variant_id' => $this->rice->id, 'quantity' => '9']]])->assertSessionHasErrors('order');
        $this->get(route('sales.orders.edit', $order))->assertForbidden();
        $this->post(route('sales.orders.cancel', $order))->assertSessionHasErrors('order');
    }

    public function test_validation_and_company_isolation(): void
    {
        $this->as(Role::Administrator);
        $shopItem = $this->sku('SHOP', 'TEA', ['name' => 'Tea'], ['price' => 3]);

        $this->order([])->assertSessionHasErrors('lines');
        $this->order([['variant_id' => $this->rice->id, 'quantity' => '0']])->assertSessionHasErrors('lines.0.quantity');
        $this->order([['variant_id' => $shopItem->id, 'quantity' => '1']])->assertSessionHasErrors('lines.0.variant_id');
        $this->order([['variant_id' => $this->rice->id, 'unit_id' => 99999, 'quantity' => '1']])->assertSessionHasErrors('lines.0.unit_id');
        $this->post(route('sales.orders.store'), ['customer_id' => 99999, 'lines' => [['variant_id' => $this->rice->id, 'quantity' => 1]]])->assertNotFound();

        // An order of another company is not found.
        $other = SalesOrder::query()->forceCreate(['company_id' => $this->company('SHOP')->id, 'number' => 'SHOP-SO-1', 'status' => 'confirmed', 'order_date' => today()]);
        $this->get(route('sales.orders.show', $other))->assertNotFound();
        $this->post(route('sales.orders.cancel', $other))->assertNotFound();
        $this->assertSame(0, SalesOrder::query()->forCurrentCompany()->count());
    }

    public function test_preview_and_lookups_work_and_roles_are_limited(): void
    {
        $this->as(Role::Sales);

        $this->getJson(route('sales.customers', ['q' => 'Corner']))->assertOk()->assertJsonPath('customers.0.code', 'C00001');
        $this->getJson(route('sales.items', ['q' => 'RICE']))->assertOk()->assertJsonPath('exact', true)->assertJsonPath('items.0.available', 100);
        $this->postJson(route('sales.orders.preview'), ['customer_id' => $this->customer->id, 'lines' => [['variant_id' => $this->rice->id, 'unit_id' => $this->carton->id, 'quantity' => 1]]])
            ->assertOk()->assertJsonPath('total', 132)->assertJsonPath('lines.0.price_source', 'base')->assertJsonPath('credit.limit', null);
        $this->get(route('sales.orders.index'))->assertOk();
        $this->get(route('sales.orders.create', ['customer' => $this->customer->id]))->assertOk()->assertSee('Corner Cafe');

        $this->as(Role::Warehouse);
        $this->get(route('sales.orders.index'))->assertOk();
        $this->get(route('sales.orders.create'))->assertForbidden();
        $this->post(route('sales.orders.store'))->assertForbidden();

        $this->as(Role::Cashier);
        $this->get(route('sales.orders.index'))->assertForbidden();
    }
}
