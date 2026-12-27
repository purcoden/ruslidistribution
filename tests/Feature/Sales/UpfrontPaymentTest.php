<?php

namespace Tests\Feature\Sales;

use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerAccount;
use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\Payment;
use App\Modules\Sales\Models\PaymentTerm;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Support\CreditCheck;
use App\Modules\Sales\Support\Receivables;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

/** ANA Food checkout: pay now (0 days), pay before delivery, or on the term staff gave the customer. */
class UpfrontPaymentTest extends TestCase
{
    use BuildsStock, BuildsTenants, RefreshDatabase;

    private ProductVariant $rice;

    private CustomerProfile $profile;

    private CustomerAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTenants();
        $food = $this->company('FOOD');
        $food->update(['gst_registered' => false]);
        $this->rice = $this->sku('FOOD', 'RICE', ['name' => 'Jasmine rice', 'type' => 'stock', 'active' => true], ['price' => 10]);
        $this->stockIn($this->rice, 'WH', 100, 6);

        $customer = Customer::query()->create(['type' => 'business', 'name' => 'Corner Cafe', 'email' => 'cafe@example.test', 'phone' => '0400 000 000']);
        $this->profile = $customer->profiles()->create(['company_id' => $food->id, 'code' => 'C1', 'status' => 'active'])->fresh();
        $this->account = CustomerAccount::query()->create(['company_id' => $food->id, 'customer_id' => $customer->id, 'name' => 'Sam', 'email' => 'cafe@example.test', 'password' => 'correct-horse-9', 'status' => 'active'])->fresh();
    }

    private function giveTerm(string $name): void
    {
        $this->profile->update(['payment_term_id' => PaymentTerm::query()->where('company_id', $this->profile->company_id)->where('name', $name)->value('id')]);
    }

    private function asCustomer(): void
    {
        $this->flushSession()->actingAs($this->account->fresh(), 'customer');
    }

    private function asStaff(Role $role = Role::Administrator): void
    {
        $this->flushSession()->actingAs($this->userWith(['FOOD' => $role]))->post(route('company.switch'), ['company_id' => $this->profile->company_id]);
    }

    /** @return list<string> */
    private function offered(): array
    {
        $this->asCustomer();

        return collect($this->getJson(route('store.api.session'))->assertOk()->json('customer.paymentMethods'))->pluck('label')->all();
    }

    private function buy(string $method, float $quantity = 10)
    {
        $this->asCustomer();

        return $this->postJson(route('store.api.checkout'), ['items' => [['productId' => $this->rice->id, 'unit' => 'pack', 'quantity' => $quantity]], 'deliveryMethod' => 'pickup', 'paymentMethod' => $method]);
    }

    private function dispatch(SalesOrder $order, float $quantity, array $extra = [])
    {
        return $this->post(route('sales.orders.dispatch.store', $order), $extra + ['location_id' => $this->location('WH')->id, 'quantities' => [$order->lines()->value('id') => $quantity]]);
    }

    private function pay(SalesOrder $order, float $amount)
    {
        return $this->post(route('sales.payments.store'), ['customer_id' => $order->customer_id, 'sales_order_id' => $order->id, 'paid_on' => today()->toDateString(), 'method' => 'bank_transfer', 'amount' => $amount]);
    }

    public function test_the_term_staff_give_a_customer_decides_what_checkout_offers(): void
    {
        // Without a term of their own customers pay straight away or before delivery.
        $this->assertSame(['Pay now (0 days)', 'Pay before delivery'], $this->offered());

        $this->giveTerm('14 days');
        $this->assertSame(['On account (14 days)', 'Pay now (0 days)', 'Pay before delivery'], $this->offered());

        $this->giveTerm('30 days EOM');
        $this->assertSame(['On account (30 days EOM)', 'Pay now (0 days)', 'Pay before delivery'], $this->offered());

        $this->giveTerm('0 days');
        $this->assertSame(['Pay now (0 days)', 'Pay before delivery'], $this->offered());

        $this->giveTerm('COD');
        $this->assertSame(['Pay before delivery'], $this->offered());
        $this->buy('account')->assertJsonValidationErrors('paymentMethod');
        $this->buy('pay_now')->assertJsonValidationErrors('paymentMethod');
    }

    public function test_pay_now_is_due_the_day_it_is_invoiced_and_does_not_hold_the_goods(): void
    {
        $this->company('FOOD')->forceFill(['bank_account_name' => 'Example Foods', 'bank_bsb' => '000-000', 'bank_account_number' => '12345678'])->save();
        $this->buy('pay_now')->assertOk()->assertJsonPath('order.paymentStatus', 'awaiting')->assertJsonPath('order.payment.amount', 100)
            ->assertJsonPath('order.payment.first', false)->assertJsonPath('order.payment.details.1.value', '000-000');

        $order = SalesOrder::query()->sole();
        $this->asStaff();
        $this->dispatch($order, 10)->assertSessionHasNoErrors();
        $invoice = Invoice::query()->sole();
        $this->assertSame([today()->toDateString(), 'Pay now (0 days)'], [$invoice->due_date->toDateString(), $invoice->payment_term_name]);
        $this->get(route('sales.invoices.pdf', $invoice))->assertOk();
    }

    public function test_goods_paid_before_delivery_wait_for_the_money(): void
    {
        $this->buy('prepaid')->assertOk()->assertJsonPath('order.payment.first', true)->assertJsonPath('order.payment.details', []);
        $order = SalesOrder::query()->sole();

        $this->asStaff();
        $this->get(route('sales.orders.show', $order))->assertOk()->assertSee('Paid before delivery')->assertSee('Record payment');
        $this->get(route('sales.orders.dispatch', $order))->assertOk()->assertSee('can’t leave yet');
        $this->get(route('sales.deliveries.index'))->assertOk()->assertSee('Waiting for payment');
        $this->get(route('sales.payments.create', ['order' => $order->id]))->assertOk()->assertSee($order->number);
        $this->dispatch($order, 10)->assertSessionHasErrors('order');

        $this->pay($order, 60)->assertRedirect(route('sales.orders.show', $order));
        $this->dispatch($order, 10)->assertSessionHasErrors('order');
        $this->assertSame(100.0, $this->onHand($this->rice, 'WH'));

        $this->pay($order, 40)->assertSessionHasNoErrors();
        // Money for an open order isn't free credit for something else.
        $this->assertSame(0.0, Receivables::unallocated($this->profile));
        $this->asCustomer();
        $this->getJson(route('store.api.orders'))->assertJsonPath('orders.0.paymentStatus', 'paid')->assertJsonPath('orders.0.payment', null);

        // Sent in two parts: both invoices are paid by what came in for the order.
        $this->asStaff();
        $this->dispatch($order, 7)->assertSessionHasNoErrors();
        $this->dispatch($order, 3)->assertSessionHasNoErrors();
        $this->assertSame([0.0, 0.0], Invoice::query()->orderBy('id')->get()->map->balance()->all());
        $this->assertSame([60.0, 40.0], Payment::query()->with('allocations')->orderBy('id')->get()->map(fn ($p) => (float) $p->allocations->sum('amount'))->all());
        $this->assertSame('completed', $order->fresh()->status);
        $this->pay($order, 5)->assertSessionHasErrors('amount');
    }

    public function test_only_someone_who_approves_orders_can_send_an_unpaid_one(): void
    {
        $this->buy('prepaid')->assertOk();
        $order = SalesOrder::query()->sole();

        $this->asStaff(Role::Warehouse);
        $this->get(route('sales.orders.dispatch', $order))->assertOk()->assertDontSee('Send it unpaid');
        $this->dispatch($order, 10, ['unpaid' => 1])->assertSessionHasErrors('order');

        $this->asStaff();
        $this->dispatch($order, 10, ['unpaid' => 1])->assertSessionHasNoErrors();
        $this->assertSame('completed', $order->fresh()->status);
        $this->assertSame(100.0, Receivables::owed($this->profile));
    }

    public function test_orders_paid_first_do_not_use_the_credit_limit(): void
    {
        $this->profile->update(['credit_limit' => 50, 'credit_policy' => 'block']);
        $quote = fn (string $method) => $this->postJson(route('store.api.quote'), ['items' => [['productId' => $this->rice->id, 'unit' => 'pack', 'quantity' => 10]], 'deliveryMethod' => 'pickup', 'paymentMethod' => $method])->assertOk()->json('refuse');
        $this->asCustomer();
        $this->assertNotNull($quote('account'));
        $this->assertNull($quote('prepaid'));

        $this->buy('account')->assertStatus(422);
        $this->buy('prepaid')->assertOk();
        $this->assertSame(0.0, CreditCheck::position($this->profile->fresh(), $this->company('FOOD'))['exposure']);
    }

    public function test_a_cancelled_order_turns_its_payment_into_credit(): void
    {
        $this->buy('prepaid')->assertOk();
        $order = SalesOrder::query()->sole();
        $this->asStaff();
        $this->pay($order, 100)->assertSessionHasNoErrors();
        $this->post(route('sales.orders.cancel', $order))->assertSessionHasNoErrors();
        $this->assertSame(100.0, Receivables::unallocated($this->profile));
    }

    public function test_staff_choose_the_ways_to_pay_and_the_bank_account(): void
    {
        $this->asStaff();
        $save = fn (array $data) => $this->put(route('settings.payment-terms.web'), $data);
        $this->get(route('settings.payment-terms.index'))->assertOk()->assertSee('Pay before delivery')->assertSee('0 days');

        $save([])->assertSessionHasErrors('web_payment_methods');
        $save(['web_payment_methods' => ['account']])->assertSessionHasErrors('web_payment_methods');
        $save(['web_payment_methods' => ['bank_transfer']])->assertSessionHasErrors('web_payment_methods.0');
        $save(['web_payment_methods' => ['prepaid'], 'bank_bsb' => '12', 'bank_account_number' => '1234 5678', 'bank_account_name' => 'X'])->assertSessionHasErrors('bank_bsb');
        $save(['web_payment_methods' => ['prepaid', 'cod'], 'bank_account_name' => 'Example Foods', 'bank_bsb' => '062 000', 'bank_account_number' => '1234 5678'])->assertSessionHasNoErrors();
        $this->assertSame(['Account name' => 'Example Foods', 'BSB' => '062-000', 'Account number' => '12345678'], $this->company('FOOD')->fresh()->bankDetails());
        $this->assertSame(['Pay before delivery', 'Cash on delivery'], $this->offered());

        $this->asStaff(Role::Warehouse);
        $save(['web_payment_methods' => ['prepaid']])->assertForbidden();
    }
}
