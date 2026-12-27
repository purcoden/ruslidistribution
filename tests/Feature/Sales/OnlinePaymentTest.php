<?php

namespace Tests\Feature\Sales;

use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerAccount;
use App\Modules\Sales\Mail\OrderReceivedMail;
use App\Modules\Sales\Models\DeliveryNote;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\OnlinePayment;
use App\Modules\Sales\Models\Payment;
use App\Modules\Sales\Models\PaymentGateway;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Support\OnlinePayments;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\BuildsTenants;
use Tests\Concerns\FakesGateways;
use Tests\TestCase;

/** Cards through Square, PayPal and Wise: at checkout, at the counter, and back again. */
class OnlinePaymentTest extends TestCase
{
    use BuildsStock, BuildsTenants, FakesGateways, RefreshDatabase;

    /** @var array<string, ProductVariant> */
    private array $items = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTenants();
        Mail::fake();
        $this->fakeGateways();
        foreach (['SHOP', 'FURN', 'FOOD'] as $code) {
            $this->company($code)->update(['prices_include_gst' => true, 'delivery_fee' => 0]);
            $this->items[$code] = $this->sku($code, 'ITEM', ['name' => 'Item', 'type' => 'stock', 'active' => true, 'web_visible' => true], ['price' => 10]);
            $this->stockIn($this->items[$code], 'WH', 50, 4);
        }
    }

    /** @return array<string, array{string, string}> */
    public static function shops(): array
    {
        return ['ANA Food' => ['FOOD', 'store'], 'ANA Furniture' => ['FURN', 'furniture'], 'ANA Shop' => ['SHOP', 'grocery']];
    }

    /** Two items for $20: as a guest in the retail shops, as a trade customer in ANA Food. */
    private function order(string $method = 'square', string $code = 'SHOP', string $routes = 'grocery'): TestResponse
    {
        if ($code === 'FOOD' && ! CustomerAccount::query()->exists()) {
            $customer = Customer::query()->create(['type' => 'business', 'name' => 'Corner Cafe', 'email' => 'cafe@example.test', 'phone' => '0400 000 000']);
            $customer->profiles()->create(['company_id' => $this->company('FOOD')->id, 'code' => 'C1', 'status' => 'active']);
            $this->actingAs(CustomerAccount::query()->create(['company_id' => $this->company('FOOD')->id, 'customer_id' => $customer->id, 'name' => 'Sam', 'email' => 'cafe@example.test', 'password' => 'correct-horse-9', 'status' => 'active'])->fresh(), 'customer');
        }

        return $this->postJson(route("{$routes}.api.checkout"), [
            'items' => [['productId' => $this->items[$code]->id, 'unit' => 'pack', 'quantity' => 2]], 'deliveryMethod' => 'pickup', 'paymentMethod' => $method,
            'phone' => '0400 222 333', 'guest' => ['name' => 'Sam Guest', 'email' => 'sam@guest.test', 'phone' => '0400 222 333'],
        ]);
    }

    private function asStaff(Role $role = Role::Administrator, string $code = 'SHOP'): void
    {
        $this->flushSession()->actingAs($this->userWith([$code => $role]), 'web')->post(route('company.switch'), ['company_id' => $this->company($code)->id]);
    }

    #[DataProvider('shops')]
    public function test_an_order_is_paid_by_card_on_squares_page(string $code, string $routes): void
    {
        $this->connect($this->company($code), 'square');
        $placed = $this->order('square', $code, $routes)->assertOk()->assertJsonPath('order.payment.options.0.id', 'square')->assertJsonPath('order.paymentStatus', 'awaiting');
        $order = SalesOrder::query()->sole();
        $this->assertTrue($order->awaitsPayment());

        $url = $placed->json('order.payment.options.0.url');
        $payment = $this->get($url)->assertRedirect('https://sandbox.square.link/u/SQ1') ? OnlinePayment::query()->sole() : null;
        $body = $this->opened['SQ1']['body'];
        $this->assertSame(['amount' => 2000, 'currency' => 'AUD'], $body['quick_pay']['price_money']);
        $this->assertSame('LOC1', $body['quick_pay']['location_id']);
        $this->assertSame(route('pay.done', $payment->token), $body['checkout_options']['redirect_url']);
        $this->assertFalse($body['checkout_options']['accepted_payment_methods']['afterpay_clearpay']);

        // Coming back proves nothing; Square's own answer does.
        $this->get(route('pay.done', $payment->token).'?status=paid')->assertOk()->assertSee('Checking your payment');
        $this->assertSame(0, Payment::query()->count());

        $this->pays($payment);
        $this->get(route('pay.done', $payment->token))->assertOk()->assertSee('Payment received')->assertSee('Visa 1111');
        $this->get(route('pay.done', $payment->token))->assertOk();
        $receipt = Payment::query()->sole();
        $this->assertSame(['square', '20.00', $order->id, null], [$receipt->method, $receipt->amount, $receipt->sales_order_id, $receipt->created_by]);
        $this->assertFalse($order->fresh()->awaitsPayment());

        // A second click doesn't charge again.
        $this->get($url)->assertOk()->assertSee('Nothing to pay');
        $this->assertCount(1, $this->opened);
    }

    public function test_paypal_money_is_collected_after_the_customer_approves(): void
    {
        $this->connect($this->company('SHOP'), 'paypal');
        $this->order('paypal')->assertOk();
        $order = SalesOrder::query()->sole();
        $this->get(OnlinePayments::payUrl($order, 'paypal'))->assertRedirect('https://www.paypal.com/checkoutnow?token=PP1');
        $payment = OnlinePayment::query()->sole();
        $this->assertSame('20.00', $this->opened['PP1']['body']['purchase_units'][0]['amount']['value']);

        // Cancelled on PayPal: nothing is paid, and the order can be paid later.
        $this->get(route('pay.done', ['token' => $payment->token, 'round' => 8]))->assertSee('We haven’t received your payment')->assertSee('Try again');

        // PayPal adds its own ?token= to the address.
        $this->pays($payment);
        $this->get(route('pay.done', $payment->token).'?token=PP1&PayerID=X')->assertSee('Payment received');
        $this->assertSame('paypal', Payment::query()->sole()->method);
        $this->assertSame(0.0, $order->fresh()->outstanding());
    }

    public function test_the_minute_check_finds_payments_of_closed_tabs(): void
    {
        $this->connect($this->company('SHOP'), 'square');
        $this->order();
        $order = SalesOrder::query()->sole();
        $this->get(OnlinePayments::payUrl($order, 'square'));
        $payment = OnlinePayment::query()->sole();

        $this->gatewaysDown = true;
        $this->artisan('payments:sync')->assertSuccessful();
        $this->assertSame('pending', $payment->fresh()->status);

        $this->gatewaysDown = false;
        $this->pays($payment);
        $this->artisan('payments:sync')->assertSuccessful();
        $this->artisan('payments:sync')->assertSuccessful();
        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertSame(1, Payment::query()->count());

        // An unpaid page is closed after a week.
        $this->order();
        $this->get(OnlinePayments::payUrl(SalesOrder::query()->latest('id')->first(), 'square'));
        $this->travel(8)->days();
        $this->artisan('payments:sync')->assertSuccessful();
        $this->assertSame('cancelled', OnlinePayment::query()->latest('id')->first()->status);
        $this->assertSame('CANCELED', $this->opened['SQ2']['state']);
    }

    public function test_changing_the_way_to_pay_closes_the_first_page(): void
    {
        $this->connect($this->company('SHOP'), 'square');
        $this->connect($this->company('SHOP'), 'paypal');
        $this->order()->assertJsonPath('order.payment.options.1.id', 'paypal');
        $order = SalesOrder::query()->sole();

        $this->get(OnlinePayments::payUrl($order, 'square'))->assertRedirect();
        $this->get(OnlinePayments::payUrl($order, 'square'))->assertRedirect();
        $this->assertCount(1, $this->opened);

        $this->get(OnlinePayments::payUrl($order, 'paypal'))->assertRedirect('https://www.paypal.com/checkoutnow?token=PP2');
        $this->assertSame('CANCELED', $this->opened['SQ1']['state']);
        $this->assertSame(['cancelled', 'pending'], OnlinePayment::query()->orderBy('id')->pluck('status')->all());

        // The link can't be pointed at another order.
        $this->get(str_replace("/pay/{$order->id}/", '/pay/999/', OnlinePayments::payUrl($order, 'square')))->assertForbidden();
    }

    public function test_only_what_is_set_up_is_offered(): void
    {
        $methods = fn () => collect($this->getJson(route('grocery.api.session'))->json('shop.guestPaymentMethods'))->pluck('id')->all();
        $this->assertNotContains('square', $methods());
        $this->order('square')->assertJsonValidationErrors('paymentMethod');

        $this->connect($this->company('SHOP'), 'square', sandbox: true);
        $this->connect($this->company('SHOP'), 'paypal', ['online' => false]);
        $this->connect($this->company('SHOP'), 'wise');
        $this->assertSame(['square', 'wise'], array_values(array_intersect($methods(), ['square', 'paypal', 'wise'])));

        // Test cards would "pay" on a live site.
        $this->app['env'] = 'production';
        $this->assertNotContains('square', $methods());
        $this->app['env'] = 'testing';

        // Another company's account isn't used.
        $this->assertSame([], PaymentGateway::online($this->company('FURN')));
    }

    public function test_wise_shows_the_link_and_staff_record_the_payment(): void
    {
        $this->connect($this->company('SHOP'), 'wise');
        $this->order('wise')->assertOk()->assertJsonPath('order.payment.options.0', ['id' => 'wise', 'label' => 'Pay with Wise', 'external' => true, 'url' => 'https://wise.com/pay/business/example']);
        $order = SalesOrder::query()->sole();
        Mail::assertQueued(OrderReceivedMail::class, fn ($m) => str_contains($html = unserialize(serialize($m))->render(), 'https://wise.com/pay/business/example') && str_contains($html, $order->number.'</strong> as the reference'));

        $this->asStaff();
        $this->post(route('sales.payments.store'), ['customer_id' => $order->customer_id, 'sales_order_id' => $order->id, 'paid_on' => today()->toDateString(), 'method' => 'wise', 'amount' => 20])->assertSessionHasNoErrors();
        $this->assertFalse($order->fresh()->awaitsPayment());
        $this->post(route('sales.payments.store'), ['customer_id' => $order->customer_id, 'sales_order_id' => $order->id, 'paid_on' => today()->toDateString(), 'method' => 'square', 'amount' => 20])->assertSessionHasErrors('method');
    }

    /** @return array<string, array{string}> */
    public static function apis(): array
    {
        return ['Square' => ['square'], 'PayPal' => ['paypal']];
    }

    #[DataProvider('apis')]
    public function test_a_refund_goes_back_the_way_it_came(string $provider): void
    {
        $this->connect($this->company('SHOP'), $provider);
        $this->order($provider);
        $order = SalesOrder::query()->sole();
        $this->get(OnlinePayments::payUrl($order, $provider));
        $payment = OnlinePayment::query()->sole();
        $this->pays($payment);
        $this->get(route('pay.done', $payment->token));

        $this->asStaff();
        $this->post(route('sales.orders.dispatch.store', $order), ['location_id' => $this->location('WH')->id, 'quantities' => [$order->lines()->sole()->id => 2]])->assertSessionHasNoErrors();
        DeliveryNote::query()->update(['delivered_at' => now()]);
        $invoice = Invoice::query()->with('lines')->sole();
        $this->assertSame(0.0, $invoice->balance());

        $line = $invoice->lines->sole()->id;
        $this->post(route('sales.refunds.store', $order), ['reason' => 'changed_mind', 'quantities' => [$line => 1]])->assertSessionHasNoErrors();
        $refund = $order->refunds()->sole();
        $this->get(route('sales.refunds.show', $refund))->assertOk()->assertSee('sent back automatically, up to $20.00');
        $this->post(route('sales.refunds.pay', $refund), ['quantities' => [$line => 1], 'method' => $provider, 'restock' => 0])->assertSessionHasNoErrors();

        $this->assertSame([1000], array_values($this->moneyBack));
        $this->assertSame('10.00', $payment->fresh()->refunded);
        $this->assertSame('-10.00', Payment::query()->latest('id')->first()->amount);
    }

    public function test_a_refund_the_provider_turns_down_changes_nothing(): void
    {
        $this->test_a_refund_goes_back_the_way_it_came('square');
        $order = SalesOrder::query()->sole();
        $line = Invoice::query()->where('type', 'invoice')->with('lines')->sole()->lines->sole()->id;
        $this->post(route('sales.refunds.store', $order), ['reason' => 'changed_mind', 'quantities' => [$line => 1]])->assertSessionHasNoErrors();
        $refund = $order->refunds()->latest('id')->first();

        $this->gatewaysDown = true;
        $this->post(route('sales.refunds.pay', $refund), ['quantities' => [$line => 1], 'method' => 'square', 'restock' => 0])->assertSessionHasErrors('method');
        $this->assertTrue($refund->fresh()->isOpen());
        $this->assertSame(1, Invoice::query()->where('type', '!=', 'invoice')->count());
    }

    public function test_money_for_a_cancelled_order_can_be_sent_back(): void
    {
        $this->connect($this->company('SHOP'), 'square');
        $this->order();
        $order = SalesOrder::query()->sole();
        $this->get(OnlinePayments::payUrl($order, 'square'));
        $payment = OnlinePayment::query()->sole();

        $this->asStaff();
        $this->post(route('sales.orders.cancel', $order))->assertSessionHasNoErrors();
        $this->pays($payment);
        $this->artisan('payments:sync');
        $this->get(route('sales.payments.index'))->assertOk()->assertSee('Paid, but without a sale')->assertSee($order->number);

        $this->post(route('sales.payments.send-back', $payment))->assertSessionHasNoErrors();
        $this->assertSame([2000], array_values($this->moneyBack));
        $this->assertSame(0.0, round((float) Payment::query()->sum('amount'), 2));
        $this->post(route('sales.payments.send-back', $payment))->assertSessionHasErrors('payment');
        $this->assertCount(1, $this->moneyBack);
        $this->get(route('sales.payments.index'))->assertDontSee('Paid, but without a sale');
    }

    /** @return array<string, array{string, string}> */
    public static function counters(): array
    {
        return ['QR code' => ['scan', 'SQ1'], 'Square Terminal' => ['terminal', 'TERM1']];
    }

    #[DataProvider('counters')]
    public function test_a_counter_sale_is_paid_through_square(string $kind, string $ref): void
    {
        $this->connect($this->company('SHOP'), 'square', ['terminal' => ['id' => 'CODE1', 'device_id' => 'DEVICE1']]);
        $this->asStaff(Role::Cashier);
        $this->get(route('pos.index'))->assertOk()->assertSee('Scan to pay');
        $sale = fn (array $tender) => $this->postJson(route('pos.store'), ['location_id' => $this->location('WH')->id, 'lines' => [['variant_id' => $this->items['SHOP']->id, 'quantity' => 2]], 'tenders' => [$tender]]);

        $card = $this->postJson(route('pos.card.store'), ['kind' => $kind, 'amount' => 20])->assertOk()->assertJsonPath('status', 'pending')->json();
        $this->assertSame($kind === 'scan', str_starts_with((string) $card['qr'], 'data:image/svg+xml;base64,'));
        if ($kind === 'terminal') {
            $this->assertSame('DEVICE1', $this->opened[$ref]['body']['checkout']['device_options']['device_id']);
        }
        $tender = ['method' => 'square', 'amount' => 20, 'online_payment' => $card['token']];
        $sale($tender)->assertJsonValidationErrors('tenders');

        $this->pays(OnlinePayment::query()->sole());
        $this->getJson(route('pos.card.show', $card['token']))->assertJsonPath('status', 'paid')->assertJsonPath('detail', 'Visa 1111');
        $sale(['amount' => 999] + $tender)->assertOk()->assertJsonPath('total', 20);
        $this->assertSame(['square', '20.00', 'Visa 1111'], [Payment::query()->sole()->method, Payment::query()->sole()->amount, Payment::query()->sole()->notes]);

        // One payment, one sale.
        $sale($tender)->assertJsonValidationErrors('tenders');
        $this->travel(10)->minutes();
        $this->assertSame(0, OnlinePayment::query()->stranded()->count());
    }

    public function test_a_card_payment_at_the_counter_can_be_cancelled(): void
    {
        $this->connect($this->company('SHOP'), 'square', ['terminal' => ['device_id' => 'DEVICE1']]);
        $this->asStaff(Role::Cashier);
        foreach (['scan', 'terminal'] as $kind) {
            $token = $this->postJson(route('pos.card.store'), ['kind' => $kind, 'amount' => 20])->json('token');
            $this->deleteJson(route('pos.card.destroy', $token))->assertOk()->assertJsonPath('status', 'cancelled');
        }

        // The customer was a moment faster.
        $token = $this->postJson(route('pos.card.store'), ['kind' => 'scan', 'amount' => 20])->json('token');
        $this->pays(OnlinePayment::query()->latest('id')->first());
        $this->deleteJson(route('pos.card.destroy', $token))->assertJsonPath('status', 'paid');

        // Never used for a sale: staff see it, cashiers of another company don't.
        $this->travel(10)->minutes();
        $this->assertSame(1, OnlinePayment::query()->stranded()->count());
        $this->asStaff(Role::Administrator, 'FURN');
        $this->getJson(route('pos.card.show', $token))->assertNotFound();
        $this->post(route('sales.payments.send-back', OnlinePayment::query()->latest('id')->first()))->assertNotFound();
    }

    public function test_the_ana_food_cashier_screen_takes_cards_too(): void
    {
        $this->connect($this->company('FOOD'), 'square');
        $this->asStaff(Role::Administrator, 'FOOD');
        $card = $this->postJson(route('store.api.staff.card.store'), ['kind' => 'scan', 'amount' => 20])->assertOk()->json();
        $this->pays(OnlinePayment::query()->sole());
        $this->getJson(route('store.api.staff.card.show', $card['token']))->assertJsonPath('status', 'paid');
        $this->postJson(route('store.api.staff.sell'), ['items' => [['productId' => $this->items['FOOD']->id, 'unit' => 'pack', 'quantity' => 2]], 'tenders' => [['method' => 'square', 'amount' => 20, 'online_payment' => $card['token']]]])
            ->assertOk()->assertJsonPath('order.grandTotal', 20);
        $this->assertSame('square', Payment::query()->sole()->method);
    }

    public function test_keys_are_checked_encrypted_and_never_shown(): void
    {
        $this->asStaff();
        $square = ['square_mode' => 'live', 'access_token' => 'wrong', 'square_online' => 1, 'square_counter' => 1];
        $this->put(route('settings.gateways.square'), $square)->assertSessionHasErrors('access_token')->assertSessionMissing('_old_input.access_token');
        $this->assertSame(0, PaymentGateway::query()->count());

        $this->put(route('settings.gateways.square'), ['access_token' => 'sq-token'] + $square)->assertSessionHasNoErrors();
        $this->put(route('settings.gateways.paypal'), ['paypal_mode' => 'live', 'client_id' => 'pp-id', 'client_secret' => 'nope', 'paypal_online' => 1])->assertSessionHasErrors('client_id');
        $this->put(route('settings.gateways.paypal'), ['paypal_mode' => 'live', 'client_id' => 'pp-id', 'client_secret' => 'pp-secret', 'paypal_online' => 1])->assertSessionHasNoErrors();
        $this->put(route('settings.gateways.wise'), ['wise_link' => 'https://wise.com.evil.test/pay', 'wise_online' => 1])->assertSessionHasErrors('wise_link');
        $this->put(route('settings.gateways.wise'), ['wise_link' => 'https://wise.com/pay/business/example', 'wise_online' => 1])->assertSessionHasNoErrors();

        $this->get(route('settings.gateways.index'))->assertOk()->assertSee('Main store')->assertDontSee('Overseas')->assertDontSee('sq-token')->assertDontSee('pp-secret');
        foreach (DB::table('payment_gateways')->pluck('credentials') as $stored) {
            $this->assertStringNotContainsString('sq-token', (string) $stored);
            $this->assertStringNotContainsString('pp-secret', (string) $stored);
        }
        $this->assertSame(0, DB::table('activity_logs')->where('description', 'like', '%sq-token%')->count());

        // Saving without a token keeps it; the other mode needs its own.
        $this->put(route('settings.gateways.square'), ['access_token' => null, 'location_id' => 'LOC2'] + $square)->assertSessionHasNoErrors();
        $account = PaymentGateway::of($this->company('SHOP'), 'square');
        $this->assertSame(['sq-token', 'LOC2'], [$account->credential('access_token'), $account->setting('location_id')]);
        $this->put(route('settings.gateways.square'), ['access_token' => null, 'square_mode' => 'test'] + $square)->assertSessionHasErrors('access_token');

        $this->delete(route('settings.gateways.destroy', 'square'))->assertSessionHasNoErrors();
        $this->assertNull(PaymentGateway::of($this->company('SHOP'), 'square'));

        $this->asStaff(Role::Cashier);
        $this->put(route('settings.gateways.square'), ['access_token' => 'sq-token'] + $square)->assertForbidden();
    }

    public function test_a_square_terminal_is_paired_with_a_code(): void
    {
        $this->connect($this->company('SHOP'), 'square');
        $this->asStaff();
        $terminal = fn () => PaymentGateway::counter($this->company('SHOP'))['terminal'];

        $this->post(route('settings.gateways.pair'), ['new' => 1])->assertSessionHasNoErrors();
        $this->get(route('settings.gateways.index'))->assertSee('EBCARJ');
        $this->post(route('settings.gateways.pair'))->assertSessionHasErrors('terminal');
        $this->assertFalse($terminal());

        $this->opened['paired'] = [];
        $this->post(route('settings.gateways.pair'))->assertSessionHasNoErrors();
        $this->assertTrue($terminal());
        $this->get(route('settings.gateways.index'))->assertSee('Paired.');
    }
}
