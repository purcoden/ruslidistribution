<?php

namespace Tests\Feature\Sales;

use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerAccount;
use App\Modules\Customers\Models\CustomerAddress;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\SalesOrder;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        $this->rice = $this->sku('FOOD', 'RICE', ['name' => 'Jasmine rice'], ['price' => 10]);
        $this->rice->product->update(['tax_code_id' => $food->taxCodes()->where('rate', 10)->value('id')]);
        $this->stockIn($this->rice, 'WH', 100, 6);
    }

    private function application(array $over = []): array
    {
        return $over + [
            'business' => 'Corner Cafe', 'abn' => '51 824 753 556', 'name' => 'Sam', 'email' => 'Sam@Cafe.test', 'phone' => '0400 000 000',
            'address_line' => '1 High St', 'suburb' => 'Parramatta', 'state' => 'NSW', 'postcode' => '2150',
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

    public function test_registration_creates_a_pending_account_that_cannot_sign_in_until_approved(): void
    {
        $this->post(route('store.register.store'), $this->application())->assertRedirect(route('store.login'));

        $account = CustomerAccount::query()->firstOrFail();
        $this->assertSame('pending', $account->status);
        $this->assertSame('hold', $account->customer->profiles()->first()->status);

        $this->post(route('store.login.store'), ['email' => 'sam@cafe.test', 'password' => 'correct-horse-9'])->assertSessionHasErrors('email');
        $this->assertGuest('customer');

        $staff = $this->userWith(['FOOD' => Role::Cashier]);
        $admin = $this->userWith(['FOOD' => Role::Administrator]);
        $this->actingAs($staff)->post(route('company.switch'), ['company_id' => $this->company('FOOD')->id]);
        $this->post(route('customers.accounts.approve', $account))->assertForbidden();
        $this->actingAs($admin)->post(route('company.switch'), ['company_id' => $this->company('FOOD')->id]);
        $this->post(route('customers.accounts.approve', $account))->assertRedirect();
        $this->get(route('customers.accounts.index'))->assertOk()->assertSee('Corner Cafe');
        auth()->guard('web')->logout();

        $this->post(route('store.login.store'), ['email' => 'sam@cafe.test', 'password' => 'correct-horse-9'])->assertRedirect(route('store.home'));
        $this->assertAuthenticated('customer');
    }

    public function test_registration_refuses_existing_email_or_abn(): void
    {
        $this->activeAccount();
        $this->post(route('store.register.store'), $this->application(['email' => 'other@cafe.test']))->assertSessionHasErrors('email');
        $this->post(route('store.register.store'), $this->application(['abn' => '11 111 111 111']))->assertSessionHasErrors('abn');
        $this->assertSame(1, CustomerAccount::query()->count());
    }

    public function test_orders_use_server_prices_and_hide_internal_data(): void
    {
        $account = $this->activeAccount();
        $this->actingAs($account, 'customer');
        $address = CustomerAddress::query()->where('customer_id', $account->customer_id)->first();

        $this->postJson(route('store.preview'), ['lines' => [['variant_id' => $this->rice->id, 'quantity' => 2, 'price' => 0.01]]])
            ->assertOk()->assertJsonPath('total', 22)->assertJsonMissingPath('lines.0.unit_cost');

        $res = $this->postJson(route('store.checkout'), ['lines' => [['variant_id' => $this->rice->id, 'quantity' => 2, 'price' => 0.01]], 'address_id' => $address->id])->assertOk();
        $order = SalesOrder::query()->firstOrFail();
        $this->assertSame('web', $order->channel);
        $this->assertSame(22.0, (float) $order->total);
        $this->assertSame('confirmed', $order->status);
        $this->get($res->json('url'))->assertOk()->assertSee($order->number);
    }

    public function test_customer_cannot_see_or_use_anothers_data(): void
    {
        $a = $this->activeAccount();
        $b = $this->activeAccount('b@other.test', '11111111111');
        $this->actingAs($a, 'customer');
        $this->postJson(route('store.checkout'), ['lines' => [['variant_id' => $this->rice->id, 'quantity' => 1]], 'address_id' => CustomerAddress::query()->where('customer_id', $a->customer_id)->first()->id])->assertOk();
        $order = SalesOrder::query()->firstOrFail();

        $this->postJson(route('store.checkout'), ['lines' => [['variant_id' => $this->rice->id, 'quantity' => 1]], 'address_id' => CustomerAddress::query()->where('customer_id', $b->customer_id)->first()->id])->assertStatus(422);

        $this->flushSession()->actingAs($b, 'customer');
        $this->get(route('store.orders.show', $order))->assertNotFound();
        $invoice = Invoice::query()->create(['company_id' => $order->company_id, 'number' => 'X', 'type' => 'invoice', 'customer_id' => $a->customer_id, 'invoice_date' => today(), 'due_date' => today()]);
        $this->get(route('store.invoices.pdf', $invoice))->assertNotFound();
    }

    public function test_disabled_account_is_signed_out_and_guests_are_redirected(): void
    {
        $this->get(route('store.home'))->assertRedirect(route('store.login'));

        $account = $this->activeAccount();
        $this->actingAs($account, 'customer')->get(route('store.home'))->assertOk();
        $account->update(['status' => 'disabled']);
        $this->get(route('store.home'))->assertRedirect(route('store.login'));
    }

    public function test_pages_render(): void
    {
        $this->get(route('store.login'))->assertOk()->assertSee('Trade sign in');
        $this->get(route('store.register'))->assertOk()->assertSee('Apply for a trade account');

        $this->actingAs($this->activeAccount(), 'customer');
        $this->getJson(route('store.items', ['q' => 'RICE']))->assertOk()->assertJsonPath('items.0.sku', 'RICE');
        $this->get(route('store.orders'))->assertOk();
        $this->get(route('store.invoices'))->assertOk();
    }
}
