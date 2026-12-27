<?php

namespace Tests\Feature\Sales;

use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerAccount;
use App\Modules\Customers\Models\CustomerAddress;
use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\PaymentTerm;
use App\Modules\Sales\Models\PriceBreak;
use App\Modules\Sales\Models\PromoCode;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Store\Notifications\StorePasswordReset;
use App\Notifications\SystemNotification;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\BuildsStock;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class StoreTest extends TestCase
{
    use BuildsStock, BuildsTenants, RefreshDatabase;

    private ProductVariant $rice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTenants();
        $food = $this->company('FOOD');
        $food->update(['gst_registered' => true, 'prices_include_gst' => false]);
        $this->rice = $this->sku('FOOD', 'RICE', ['name' => 'Jasmine rice', 'type' => 'stock', 'active' => true], ['price' => 10]);
        $this->rice->product->update(['tax_code_id' => $food->taxCodes()->where('rate', 10)->value('id')]);
        $this->stockIn($this->rice, 'WH', 100, 6);
    }

    private function application(array $over = []): array
    {
        return $over + [
            'storeName' => 'Corner Cafe', 'abn' => '51 824 753 556', 'name' => 'Sam', 'email' => 'Sam@Cafe.test', 'phone' => '0400 000 000',
            'address' => '1 High St', 'suburb' => 'Parramatta', 'state' => 'NSW', 'postcode' => '2150',
            'password' => 'correct-horse-9', 'password_confirmation' => 'correct-horse-9',
        ];
    }

    private function activeAccount(string $email = 'sam@cafe.test', string $abn = '51824753556'): CustomerAccount
    {
        $food = $this->company('FOOD');
        $customer = Customer::query()->create(['type' => 'business', 'name' => 'Cafe '.$email, 'email' => $email, 'abn' => $abn]);
        $customer->profiles()->create(['company_id' => $food->id, 'code' => 'C'.random_int(10000, 99999), 'status' => 'active']);
        $customer->addresses()->create(['company_id' => $food->id, 'address_line' => '1 High St', 'suburb' => 'Parramatta', 'state' => 'NSW', 'postcode' => '2150', 'is_default' => true]);

        return CustomerAccount::query()->create(['company_id' => $food->id, 'customer_id' => $customer->id, 'name' => 'Sam', 'email' => $email, 'password' => 'correct-horse-9', 'status' => 'active'])->fresh();
    }

    private function cart(float $quantity = 2, array $over = []): array
    {
        return $over + ['items' => [['productId' => $this->rice->id, 'unit' => 'pack', 'quantity' => $quantity]]];
    }

    private function staff(Role $role)
    {
        $user = $this->userWith(['FOOD' => $role]);
        $this->actingAs($user)->post(route('company.switch'), ['company_id' => $this->company('FOOD')->id]);

        return $user;
    }

    public function test_the_shop_lives_at_ana_food_and_old_store_links_redirect(): void
    {
        $this->assertSame(url('/ana-food'), route('store.app'));
        $this->get('/ana-food')->assertOk()->assertSee('data-api="'.url('/ana-food/api').'"', false);
        $this->getJson('/ana-food/api/session')->assertOk();

        $this->get('/store')->assertRedirect('/ana-food')->assertStatus(301);
        $this->get('/store/login')->assertRedirect('/ana-food/login');
        $this->get('/ana-food/login')->assertRedirect('/ana-food#account');
        $this->get('/admin-panel/settings/store')->assertRedirect(); // the admin page keeps its own address
    }

    public function test_the_app_page_and_session_load(): void
    {
        $this->get(route('store.app'))->assertOk()->assertSee('id="root"', false)->assertHeader('Cache-Control');

        $this->getJson(route('store.api.session'))->assertOk()
            ->assertJsonPath('customer', null)->assertJsonPath('staff', null)
            ->assertJsonPath('shop.gstRegistered', true)->assertJsonStructure(['csrfToken', 'shop' => ['name', 'deliveryMethods']]);
    }

    public function test_guests_see_the_catalogue_without_prices_and_customers_see_theirs(): void
    {
        $hidden = $this->sku('FOOD', 'HIDDEN', ['type' => 'stock', 'active' => true, 'web_visible' => false]);

        $guest = $this->getJson(route('store.api.catalog'))->assertOk();
        $this->assertSame([(string) $this->rice->id], collect($guest->json('products'))->pluck('id')->all());
        $this->assertEquals(0, $guest->json('products.0.pricePerPack'));
        $this->assertFalse($guest->json('pricesShown'));
        $this->assertStringNotContainsString('cost', strtolower(json_encode($guest->json('products.0'))));

        $this->actingAs($this->activeAccount(), 'customer');
        $mine = $this->getJson(route('store.api.catalog'))->assertOk();
        $this->assertEquals(10, $mine->json('products.0.pricePerPack'));
        $this->assertEquals(100, $mine->json('products.0.stockPacks'));
        $this->assertNotContains((string) $hidden->id, collect($mine->json('products'))->pluck('id')->all());
    }

    public function test_registration_creates_a_pending_account_that_cannot_sign_in_until_approved(): void
    {
        $this->postJson(route('store.api.register'), $this->application())->assertOk()->assertJsonStructure(['message']);

        $account = CustomerAccount::query()->firstOrFail();
        $this->assertSame('pending', $account->status);
        $this->assertSame('sam@cafe.test', $account->email);
        $this->assertSame('hold', $account->customer->profiles()->first()->status);

        $this->postJson(route('store.api.login'), ['email' => 'sam@cafe.test', 'password' => 'correct-horse-9'])->assertStatus(422)->assertJsonValidationErrors('email');
        $this->assertGuest('customer');

        $this->staff(Role::Administrator);
        $this->post(route('customers.accounts.approve', $account))->assertRedirect();
        auth()->guard('web')->logout();

        $this->postJson(route('store.api.login'), ['email' => 'SAM@cafe.test', 'password' => 'correct-horse-9'])->assertOk();
        $this->assertAuthenticated('customer');
        $this->getJson(route('store.api.session'))->assertJsonPath('customer.email', 'sam@cafe.test');
    }

    public function test_customer_pages_show_the_web_login_status_and_approve_it(): void
    {
        $this->postJson(route('store.api.register'), $this->application())->assertOk();
        $account = CustomerAccount::query()->firstOrFail();

        $this->staff(Role::Administrator);
        $this->get(route('customers.index'))->assertOk()->assertSee('Web login')->assertSee('Awaiting approval')->assertSee('1 to approve');
        $this->get(route('customers.show', $account->customer))->assertOk()->assertSee('Web store login')->assertSee('Approve login');

        $this->post(route('customers.accounts.approve', $account))->assertRedirect();
        $this->assertSame('active', $account->fresh()->status);
        $this->get(route('customers.show', $account->customer))->assertDontSee('Approve login')->assertSee('Disable login');
    }

    public function test_registration_refuses_existing_email_or_abn_and_weak_passwords(): void
    {
        $this->activeAccount();
        $this->postJson(route('store.api.register'), $this->application(['email' => 'other@cafe.test']))->assertJsonValidationErrors('email');
        $this->postJson(route('store.api.register'), $this->application(['abn' => '11 111 111 111']))->assertJsonValidationErrors('abn');
        $this->postJson(route('store.api.register'), $this->application(['email' => 'new@cafe.test', 'abn' => '53 004 085 616', 'password' => 'short', 'password_confirmation' => 'short']))
            ->assertJsonValidationErrors('password');
        $this->assertSame(1, CustomerAccount::query()->count());
    }

    public function test_registration_works_without_an_abn(): void
    {
        // A customer on file without an ABN must not block an application without one.
        Customer::query()->create(['type' => 'person', 'name' => 'Walk-in', 'email' => 'walkin@example.test']);

        $this->postJson(route('store.api.register'), $this->application(['abn' => null]))->assertOk();
        $this->assertNull(CustomerAccount::query()->firstOrFail()->customer->abn);

        $this->postJson(route('store.api.register'), $this->application(['email' => 'two@cafe.test', 'abn' => '']))->assertOk();
        $this->assertSame(2, CustomerAccount::query()->count());
    }

    public function test_checkout_uses_server_prices_breaks_promo_and_delivery_fee(): void
    {
        $food = $this->company('FOOD');
        $food->update(['delivery_fee' => 15, 'free_delivery_over' => 200]);
        PriceBreak::query()->forceCreate(['company_id' => $food->id, 'variant_id' => $this->rice->id, 'unit_id' => null, 'min_quantity' => 10, 'price' => 9]);
        PromoCode::query()->forceCreate(['company_id' => $food->id, 'code' => 'SAVE5', 'percent' => 5, 'active' => true]);
        $account = $this->activeAccount();
        $this->actingAs($account, 'customer');

        // 2 × $10 plus GST, and $15 delivery with its GST in it.
        $this->postJson(route('store.api.quote'), $this->cart(2) + ['deliveryMethod' => 'delivery'])->assertOk()
            ->assertJsonPath('totals.subtotal', 20)->assertJsonPath('totals.shippingFee', 15)->assertJsonPath('totals.shippingGst', 1.36)->assertJsonPath('totals.grandTotal', 37);

        // 10 reach the break at $9; the promo takes 5% off the goods; pick-up has no fee.
        $quote = $this->postJson(route('store.api.quote'), $this->cart(10) + ['deliveryMethod' => 'pickup', 'promoCode' => 'save5'])->assertOk();
        $this->assertEquals(8.55, $quote->json('lines.0.paidUnitPrice'));
        $this->assertTrue($quote->json('promo.valid'));
        $this->assertEquals(0, $quote->json('totals.shippingFee'));
        $this->assertEquals(94.05, $quote->json('totals.grandTotal'));

        $this->postJson(route('store.api.quote'), $this->cart(2) + ['promoCode' => 'NOPE'])->assertOk()->assertJsonPath('promo.valid', false);

        $res = $this->postJson(route('store.api.checkout'), $this->cart(10, [
            'deliveryMethod' => 'pickup', 'paymentMethod' => 'pay_now', 'promoCode' => 'SAVE5', 'reference' => 'PO-7',
            'items' => [['productId' => $this->rice->id, 'unit' => 'pack', 'quantity' => 10, 'unitPrice' => 0.01]],
        ]))->assertOk();

        $order = SalesOrder::query()->firstOrFail();
        $this->assertSame('web', $order->channel);
        $this->assertSame('pickup', $order->delivery_method);
        $this->assertSame('pay_now', $order->payment_method);
        $this->assertSame('SAVE5', $order->promo_code);
        $this->assertEquals(94.05, (float) $order->total);
        $this->assertSame(1, PromoCode::query()->value('used_count'));
        $res->assertJsonPath('order.orderNumber', $order->number)->assertJsonPath('order.customerReference', 'PO-7');
        $this->assertStringNotContainsString('unit_cost', $res->getContent());

        $this->getJson(route('store.api.orders'))->assertOk()->assertJsonPath('orders.0.orderNumber', $order->number);
    }

    public function test_delivery_needs_an_address_and_only_offered_payment_methods(): void
    {
        $account = $this->activeAccount();
        $this->actingAs($account, 'customer');
        $address = CustomerAddress::query()->where('customer_id', $account->customer_id)->firstOrFail();

        $this->postJson(route('store.api.checkout'), $this->cart(1, ['deliveryMethod' => 'delivery', 'paymentMethod' => 'prepaid']))->assertJsonValidationErrors('destinations');
        $this->postJson(route('store.api.checkout'), $this->cart(1, ['deliveryMethod' => 'delivery', 'paymentMethod' => 'nope', 'destinations' => [['addressId' => $address->id]]]))->assertJsonValidationErrors('paymentMethod');

        $this->postJson(route('store.api.checkout'), $this->cart(1, ['deliveryMethod' => 'delivery', 'paymentMethod' => 'prepaid', 'destinations' => [
            ['recipient' => 'Kim', 'phone' => '0400 222 333', 'address' => '9 Other St', 'suburb' => 'Ryde', 'state' => 'NSW', 'postcode' => '2112']]]))->assertOk();
        $this->assertSame('Kim · 9 Other St, Ryde NSW 2112', SalesOrder::query()->value('delivery_address'));
    }

    public function test_customer_cannot_see_or_use_anothers_data(): void
    {
        $a = $this->activeAccount();
        $b = $this->activeAccount('b@other.test', '53004085616');
        $this->actingAs($a, 'customer');
        $this->postJson(route('store.api.checkout'), $this->cart(1, ['deliveryMethod' => 'delivery', 'paymentMethod' => 'prepaid',
            'destinations' => [['addressId' => CustomerAddress::query()->where('customer_id', $b->customer_id)->value('id')]]]))->assertJsonValidationErrors('destinations.0.addressId');
        $this->postJson(route('store.api.checkout'), $this->cart(1, ['deliveryMethod' => 'pickup', 'paymentMethod' => 'prepaid']))->assertOk();
        $order = SalesOrder::query()->firstOrFail();

        $this->flushSession()->actingAs($b, 'customer');
        $this->getJson(route('store.api.orders'))->assertOk()->assertJsonCount(0, 'orders');
        $invoice = Invoice::query()->create(['company_id' => $order->company_id, 'number' => 'X', 'type' => 'invoice', 'customer_id' => $a->customer_id, 'invoice_date' => today(), 'due_date' => today()]);
        $this->get(route('store.api.invoices.pdf', $invoice))->assertNotFound();
    }

    public function test_guests_and_disabled_accounts_get_401_and_cannot_reach_staff_endpoints(): void
    {
        $this->getJson(route('store.api.orders'))->assertUnauthorized();
        $this->postJson(route('store.api.checkout'), $this->cart())->assertUnauthorized();

        $account = $this->activeAccount();
        $this->actingAs($account, 'customer');
        $this->getJson(route('store.api.orders'))->assertOk();
        $this->getJson(route('store.api.staff.partners'))->assertUnauthorized();
        $this->postJson(route('store.api.staff.sell'), $this->cart(1, ['tenders' => [['method' => 'cash', 'amount' => 50]]]))->assertUnauthorized();

        $account->update(['status' => 'disabled']);
        $this->getJson(route('store.api.orders'))->assertUnauthorized();
    }

    public function test_favourites_are_kept_per_account(): void
    {
        $this->actingAs($this->activeAccount(), 'customer');
        $this->postJson(route('store.api.favorites.toggle'), ['productId' => $this->rice->id])->assertOk()->assertJsonPath('ids', [(string) $this->rice->id]);
        $this->getJson(route('store.api.favorites'))->assertJsonPath('ids', [(string) $this->rice->id]);
        $this->postJson(route('store.api.favorites.toggle'), ['productId' => $this->rice->id])->assertJsonPath('ids', []);
    }

    public function test_password_reset_only_for_active_accounts(): void
    {
        Notification::fake();
        $account = $this->activeAccount();
        CustomerAccount::query()->create(['company_id' => $account->company_id, 'customer_id' => $account->customer_id, 'name' => 'P', 'email' => 'pending@cafe.test', 'password' => 'x-password-1', 'status' => 'pending']);

        $this->postJson(route('store.api.password.forgot'), ['email' => 'pending@cafe.test'])->assertOk();
        $this->postJson(route('store.api.password.forgot'), ['email' => 'nobody@cafe.test'])->assertOk();
        Notification::assertNothingSent();

        $this->postJson(route('store.api.password.forgot'), ['email' => 'sam@cafe.test'])->assertOk();
        $token = null;
        Notification::assertSentTo($account, StorePasswordReset::class, function (StorePasswordReset $n) use (&$token) {
            $token = $n->token;

            return true;
        });

        $this->postJson(route('store.api.password.reset'), ['token' => 'wrong', 'email' => 'sam@cafe.test', 'password' => 'new-password-22', 'password_confirmation' => 'new-password-22'])
            ->assertJsonValidationErrors('email');
        $this->postJson(route('store.api.password.reset'), ['token' => $token, 'email' => 'sam@cafe.test', 'password' => 'new-password-22', 'password_confirmation' => 'new-password-22'])->assertOk();
        $this->postJson(route('store.api.login'), ['email' => 'sam@cafe.test', 'password' => 'new-password-22'])->assertOk();
    }

    public function test_cashier_sells_from_the_shop_with_discount_limits_and_on_account(): void
    {
        $food = $this->company('FOOD');
        $food->update(['pos_max_discount' => 5]);
        $this->staff(Role::Cashier);

        $this->getJson(route('store.api.session'))->assertJsonPath('staff.canSell', true)->assertJsonPath('staff.maxDiscount', 5);
        $this->postJson(route('store.api.staff.quote'), $this->cart(3))->assertOk()->assertJsonPath('totals.grandTotal', 33);

        $this->postJson(route('store.api.staff.sell'), $this->cart(3, ['discountPercent' => 10, 'tenders' => [['method' => 'cash', 'amount' => 50]]]))
            ->assertJsonValidationErrors('discount_percent');

        $res = $this->postJson(route('store.api.staff.sell'), $this->cart(3, ['tenders' => [['method' => 'cash', 'amount' => 50]]]))->assertOk();
        $res->assertJsonPath('order.source', 'pos')->assertJsonPath('order.changeAmount', 17);
        $this->assertSame(97.0, $this->onHand($this->rice, 'WH'));

        // On account needs a customer on credit terms; the invoice stays open until it's paid.
        $customer = Customer::query()->create(['type' => 'business', 'name' => 'Deli']);
        $term = PaymentTerm::query()->forceCreate(['company_id' => $food->id, 'name' => 'Net 14', 'type' => 'days', 'days' => 14]);
        $profile = CustomerProfile::query()->forceCreate(['company_id' => $food->id, 'customer_id' => $customer->id, 'code' => 'C9', 'status' => 'active', 'payment_term_id' => $term->id, 'credit_limit' => 1000]);

        $this->postJson(route('store.api.staff.sell'), $this->cart(1, ['tenders' => [['method' => 'account', 'amount' => 11]]]))->assertStatus(422);
        $this->postJson(route('store.api.staff.sell'), $this->cart(2, ['partnerId' => $profile->id, 'tenders' => [['method' => 'account', 'amount' => 22]]]))->assertOk();
        $invoice = Invoice::query()->where('customer_id', $customer->id)->firstOrFail();
        $this->assertEquals(22, $invoice->balance());
        $this->assertSame(today()->addDays(14)->toDateString(), $invoice->due_date->toDateString());
    }

    public function test_staff_lists_and_adds_partners_by_permission(): void
    {
        $this->staff(Role::Cashier);
        $this->getJson(route('store.api.staff.partners'))->assertOk();
        $this->postJson(route('store.api.staff.partners'), ['name' => 'New Deli', 'phone' => '0400 111 222', 'tier' => 'retail'])->assertForbidden();

        $this->staff(Role::Sales);
        $this->postJson(route('store.api.staff.partners'), ['name' => 'New Deli', 'ownerName' => 'Ana', 'phone' => '0400 111 222', 'address' => '2 Low St', 'suburb' => 'Ryde', 'state' => 'NSW', 'postcode' => '2112', 'tier' => 'retail'])
            ->assertOk()->assertJsonPath('partner.name', 'New Deli');
        $this->getJson(route('store.api.staff.orders'))->assertOk();
    }

    public function test_enquiry_notifies_customer_staff(): void
    {
        Notification::fake();
        $admin = $this->userWith(['FOOD' => Role::Administrator]);

        $this->postJson(route('store.api.enquiry'), ['fullName' => 'Ana', 'businessName' => 'Deli', 'email' => 'not-an-email', 'phone' => '0400 000 000'])->assertJsonValidationErrors('email');
        $this->postJson(route('store.api.enquiry'), ['fullName' => 'Ana', 'businessName' => 'Deli', 'email' => 'ana@deli.test', 'phone' => '0400 000 000', 'notes' => 'Pepper'])->assertOk();
        Notification::assertSentTo($admin, SystemNotification::class);
    }
}
