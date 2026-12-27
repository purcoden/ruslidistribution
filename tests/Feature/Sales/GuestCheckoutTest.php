<?php

namespace Tests\Feature\Sales;

use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerAccount;
use App\Modules\Sales\Mail\InvoiceMail;
use App\Modules\Sales\Mail\OrderReceivedMail;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\PointEntry;
use App\Modules\Sales\Models\PriceLevel;
use App\Modules\Sales\Models\SalesOrder;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

/** Ordering without an account in ANA Furniture and ANA Shop. */
class GuestCheckoutTest extends TestCase
{
    use BuildsStock, BuildsTenants, RefreshDatabase;

    private const GUEST = ['name' => 'Sam Guest', 'email' => 'Sam@Guest.test', 'phone' => '0400 222 333'];

    private const ADDRESS = ['recipient' => 'Sam Guest', 'phone' => '0400 222 333', 'address' => '1 High St', 'suburb' => 'Ryde', 'state' => 'NSW', 'postcode' => '2112', 'save' => true];

    /** @var array<string, ProductVariant> */
    private array $items = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTenants();
        Mail::fake();
        foreach (['FURN', 'SHOP', 'FOOD'] as $code) {
            $this->company($code)->update(['delivery_fee' => 12, 'prices_include_gst' => true, 'points_per_dollar' => 20, 'points_earn' => 1, 'points_signup' => 50]);
            $this->items[$code] = $this->sku($code, 'ITEM', ['name' => 'Item', 'type' => 'stock', 'active' => true, 'web_visible' => true], ['price' => 10]);
            $this->stockIn($this->items[$code], 'WH', 50, 4);
        }
    }

    /** @return array<string, array{string, string}> */
    public static function shops(): array
    {
        return ['ANA Furniture' => ['FURN', 'furniture'], 'ANA Shop' => ['SHOP', 'grocery']];
    }

    private function order(string $code = 'SHOP', string $routes = 'grocery', array $over = []): TestResponse
    {
        return $this->postJson(route("{$routes}.api.checkout"), $over + [
            'items' => [['productId' => $this->items[$code]->id, 'unit' => 'pack', 'quantity' => 2]],
            'deliveryMethod' => 'delivery', 'paymentMethod' => 'bank_transfer', 'destinations' => [self::ADDRESS], 'guest' => self::GUEST,
        ]);
    }

    #[DataProvider('shops')]
    public function test_a_guest_orders_and_then_keeps_the_order_in_an_account(string $code, string $routes): void
    {
        $methods = collect($this->getJson(route("{$routes}.api.session"))->assertOk()->assertJsonPath('customer', null)->json('shop.guestPaymentMethods'))->pluck('id');
        $this->assertContains('bank_transfer', $methods);
        $this->assertNotContains('account', $methods);

        $this->postJson(route("{$routes}.api.quote"), ['guest' => true, 'items' => [['productId' => $this->items[$code]->id, 'unit' => 'pack', 'quantity' => 2]], 'deliveryMethod' => 'delivery', 'places' => [['suburb' => 'Ryde', 'postcode' => '2112']], 'points' => 100])
            ->assertOk()->assertJsonPath('totals.shippingFee', 12)->assertJsonPath('totals.grandTotal', 32)->assertJsonPath('points.used', 0);
        $this->order($code, $routes)->assertOk()->assertJsonPath('order.grandTotal', 32);

        $order = SalesOrder::query()->with('customer.addresses')->sole();
        $this->assertSame($this->company($code)->id, $order->company_id);
        $this->assertSame('confirmed', $order->status);
        $this->assertTrue($order->customer->isGuest());
        $this->assertNull($order->customer->email);
        $this->assertSame('sam@guest.test', $order->customer->contactEmail());
        $this->assertGuest('customer');
        Mail::assertQueued(OrderReceivedMail::class, fn ($m) => $m->hasTo('sam@guest.test') && ! str_contains(unserialize(serialize($m))->render(), 'See your orders'));

        $this->postJson(route("{$routes}.api.register"), self::GUEST + ['password' => 'correct-horse-9', 'password_confirmation' => 'correct-horse-9'])->assertOk();
        $account = CustomerAccount::query()->sole();
        $this->assertSame($order->customer_id, $account->customer_id);
        $this->assertFalse($account->customer->isGuest());
        $this->assertSame('sam@guest.test', $account->customer->email);
        $this->getJson(route("{$routes}.api.orders"))->assertOk()->assertJsonPath('orders.0.orderNumber', $order->number);
        $this->getJson(route("{$routes}.api.session"))->assertJsonPath('customer.points.balance', 50);
    }

    public function test_a_guest_never_gets_into_an_existing_customer(): void
    {
        $shop = $this->company('SHOP');
        $level = PriceLevel::query()->forceCreate(['company_id' => $shop->id, 'name' => 'Friends', 'discount_percent' => 50, 'sort' => 9, 'active' => true]);
        $known = Customer::query()->create(['type' => 'individual', 'name' => 'Sam', 'email' => 'sam@guest.test']);
        $known->profiles()->create(['company_id' => $shop->id, 'code' => 'K1', 'status' => 'active', 'price_level_id' => $level->id]);
        $theirs = $known->addresses()->create(['company_id' => $shop->id, 'address_line' => '9 Secret St', 'suburb' => 'Ryde', 'state' => 'NSW', 'postcode' => '2112']);

        $this->order(over: ['destinations' => [['addressId' => $theirs->id]]])->assertJsonValidationErrors('destinations.0.addressId');
        $this->order()->assertOk()->assertJsonPath('order.grandTotal', 32);
        $this->assertNotSame($known->id, SalesOrder::query()->sole()->customer_id);

        // Nor does signing up with someone's email bring their guest orders from another browser.
        $this->flushSession();
        $this->order(over: ['guest' => ['email' => 'other@guest.test'] + self::GUEST])->assertOk();
        $this->flushSession();
        $this->postJson(route('grocery.api.register'), ['email' => 'other@guest.test', 'password' => 'correct-horse-9', 'password_confirmation' => 'correct-horse-9'] + self::GUEST)->assertOk();
        $this->getJson(route('grocery.api.orders'))->assertOk()->assertJsonCount(0, 'orders');
    }

    public function test_ordering_twice_in_one_browser_makes_one_guest(): void
    {
        $this->order()->assertOk();
        $this->order(over: ['guest' => ['phone' => '0400 999 999'] + self::GUEST])->assertOk();
        $this->assertSame(1, Customer::query()->whereNotNull('guest_email')->count());
        $this->assertSame('0400 999 999', Customer::query()->whereNotNull('guest_email')->sole()->phone);

        // The same email from another browser is a new guest, and no error.
        $this->flushSession();
        $this->order()->assertOk();
        $this->assertSame(2, Customer::query()->where('guest_email', 'sam@guest.test')->count());
    }

    public function test_it_needs_real_contact_details_and_leaves_nothing_behind_when_refused(): void
    {
        $this->order(over: ['guest' => ['name' => '', 'email' => 'x', 'phone' => '1']])->assertJsonValidationErrors(['guest.name', 'guest.email', 'guest.phone']);
        $this->order(over: ['guest' => ['name' => 'Win at www.spam.test'] + self::GUEST])->assertJsonValidationErrors('guest.name');
        $this->order(over: ['paymentMethod' => 'account'])->assertJsonValidationErrors('paymentMethod');
        $this->order(over: ['promoCode' => 'NOPE'])->assertUnprocessable();
        $this->order(over: ['items' => [['productId' => $this->items['SHOP']->id, 'unit' => 'pack', 'quantity' => 1, 'destination' => 3]]])->assertUnprocessable();
        $this->assertSame(0, Customer::query()->whereNotNull('guest_email')->count());
        $this->assertSame(0, SalesOrder::query()->count());
    }

    public function test_an_ended_sign_in_is_not_a_guest_and_ana_food_has_none(): void
    {
        $this->order(over: ['guest' => null])->assertUnauthorized();
        $this->order('FOOD', 'store', ['paymentMethod' => 'pay_now'])->assertUnauthorized();
        $this->getJson(route('store.api.session'))->assertJsonPath('shop.guestPaymentMethods', []);
    }

    public function test_repeated_orders_with_one_email_are_slowed_down(): void
    {
        foreach (range(1, 8) as $i) {
            $this->order()->assertOk();
        }
        $this->order()->assertTooManyRequests();
        $this->order(over: ['guest' => ['email' => 'someone@else.test'] + self::GUEST])->assertOk();
    }

    public function test_guests_earn_no_points_and_staff_see_who_they_are(): void
    {
        $this->order()->assertOk();
        $order = SalesOrder::query()->sole();

        $this->flushSession()->actingAs($this->userWith(['SHOP' => Role::Administrator]))->post(route('company.switch'), ['company_id' => $order->company_id]);
        $this->get(route('customers.index', ['q' => 'sam@guest']))->assertOk()->assertSee('Sam Guest')->assertSee('sam@guest.test')->assertSee('>Guest</span>', false);
        $this->get(route('customers.show', $order->customer_id))->assertOk()->assertSee('sam@guest.test')->assertSee('</span>Guest</span>', false);
        $this->get(route('customers.edit', $order->customer_id))->assertOk()->assertSee('Ordered as a guest with sam@guest.test');
        $this->get(route('sales.orders.show', $order))->assertOk()->assertSee('Sam Guest');

        $this->post(route('sales.orders.dispatch.store', $order), ['location_id' => $this->location('WH')->id, 'quantities' => [$order->lines()->value('id') => 2]])->assertSessionHasNoErrors();
        Mail::assertQueued(InvoiceMail::class, fn ($m) => $m->hasTo('sam@guest.test'));
        $invoice = Invoice::query()->sole();
        $this->post(route('sales.payments.store'), ['customer_id' => $order->customer_id, 'amount' => $invoice->total, 'method' => 'bank_transfer', 'paid_on' => today()->toDateString(), 'allocations' => [$invoice->id => $invoice->total]])->assertSessionHasNoErrors();
        $this->assertSame(0.0, $invoice->fresh()->balance());
        $this->assertSame(0, PointEntry::query()->count());
    }
}
