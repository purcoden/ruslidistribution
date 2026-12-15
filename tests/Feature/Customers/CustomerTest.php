<?php

namespace Tests\Feature\Customers;

use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerAddress;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class CustomerTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
        $this->actingAs($this->userWith(['SHOP' => Role::Administrator, 'FOOD' => Role::Administrator]));
    }

    private function addCustomer(array $data = []): Customer
    {
        $this->post(route('customers.store'), $data + ['type' => 'individual', 'name' => 'Jane Citizen', 'email' => 'Jane@Example.com', 'phone' => '+61 412 345 678'])
            ->assertSessionHasNoErrors();

        return Customer::query()->latest('id')->firstOrFail();
    }

    private function switchTo(string $code): void
    {
        $this->post(route('company.switch'), ['company_id' => $this->company($code)->id]);
    }

    public function test_admin_adds_a_customer_with_a_profile_for_this_company(): void
    {
        $customer = $this->addCustomer();

        $this->assertSame('jane@example.com', $customer->email);
        $this->assertSame('0412345678', $customer->phone_digits);
        $profile = $customer->profiles()->sole();
        $this->assertSame($this->company('SHOP')->id, $profile->company_id);
        $this->assertSame('C00001', $profile->code);
        $this->assertSame('active', $profile->status);

        $this->get(route('customers.index'))->assertOk()->assertSee('Jane Citizen');
        $this->get(route('customers.index', ['q' => '0412 345']))->assertSee('Jane Citizen');
        $this->get(route('customers.show', $customer))->assertOk()->assertSee('C00001');
    }

    public function test_other_companies_only_see_the_customer_once_added(): void
    {
        $customer = $this->addCustomer();
        $this->switchTo('FOOD');

        $this->assertSame(0, $this->get(route('customers.index'))->viewData('profiles')->total());
        $this->get(route('customers.show', $customer))->assertNotFound();

        $this->getJson(route('customers.lookup', ['email' => 'jane@example.com']))
            ->assertOk()->assertJsonPath('matches.0.name', 'Jane Citizen')->assertJsonPath('matches.0.here', false)->assertJsonPath('matches.0.match', 'email');
        $this->getJson(route('customers.lookup', ['phone' => '0412 345 678']))->assertJsonPath('matches.0.match', 'phone');

        // Creating the same email again is refused; adding the existing customer works.
        $this->post(route('customers.store'), ['type' => 'individual', 'name' => 'Jane C', 'email' => 'jane@example.com'])->assertSessionHasErrors('email');
        $this->post(route('customers.attach', $customer))->assertRedirect(route('customers.show', $customer));

        $this->assertSame(2, $customer->profiles()->count());
        $this->get(route('customers.show', $customer))->assertOk()->assertSee('also shops at 1 other store');
    }

    public function test_business_customers_need_a_valid_abn(): void
    {
        $this->post(route('customers.store'), ['type' => 'business', 'name' => 'Sunrise Grocers', 'abn' => '12 345 678 901'])->assertSessionHasErrors('abn');
        $customer = $this->addCustomer(['type' => 'business', 'name' => 'Sunrise Grocers', 'contact_name' => 'Ali', 'abn' => '51 824 753 556', 'email' => 'buy@example.com']);

        $this->assertSame('51824753556', $customer->abn);
        $this->getJson(route('customers.lookup', ['abn' => '51824753556', 'except' => $customer->id]))->assertJsonCount(0, 'matches');
    }

    public function test_profile_status_and_shared_details_are_updated(): void
    {
        $customer = $this->addCustomer();

        $this->put(route('customers.update', $customer), ['type' => 'individual', 'name' => 'Jane Citizen', 'email' => 'jane@example.com', 'phone' => '0412 345 678', 'code' => 'c00001', 'status' => 'blocked', 'notes' => 'Pays late'])
            ->assertSessionHasNoErrors();

        $this->assertSame('blocked', $customer->profiles()->sole()->status);
        $this->assertDatabaseHas('activity_logs', ['event' => 'customer.updated']);
    }

    public function test_addresses_are_per_company_with_one_default(): void
    {
        $customer = $this->addCustomer();
        $address = ['recipient' => 'Jane', 'address_line' => '1 George St', 'suburb' => 'Sydney', 'state' => 'NSW', 'postcode' => '2000'];

        $this->post(route('customers.addresses.store', $customer), $address)->assertSessionHasNoErrors();
        $this->post(route('customers.addresses.store', $customer), ['label' => 'Work', 'is_default' => '1'] + $address)->assertSessionHasNoErrors();
        $this->post(route('customers.addresses.store', $customer), ['postcode' => '200'] + $address)->assertSessionHasErrors('postcode');

        [$home, $work] = CustomerAddress::query()->orderBy('id')->get()->all();
        $this->assertFalse($home->is_default);
        $this->assertTrue($work->is_default);

        $this->post(route('customers.addresses.default', [$customer, $home]))->assertRedirect();
        $this->assertTrue($home->refresh()->is_default);
        $this->assertFalse($work->refresh()->is_default);

        $this->delete(route('customers.addresses.destroy', [$customer, $home]))->assertRedirect();
        $this->assertTrue($work->refresh()->is_default);

        // Another company has its own addresses and cannot touch these.
        $this->post(route('customers.attach', $customer));
        $this->switchTo('FOOD');
        $this->post(route('customers.attach', $customer));
        $this->assertSame(0, $this->get(route('customers.show', $customer))->viewData('addresses')->count());
        $this->get(route('customers.addresses.edit', [$customer, $work]))->assertNotFound();
        $this->delete(route('customers.addresses.destroy', [$customer, $work]))->assertNotFound();
    }

    public function test_removing_keeps_the_customer_for_other_companies(): void
    {
        $customer = $this->addCustomer();
        $this->switchTo('FOOD');
        $this->post(route('customers.attach', $customer));

        $this->delete(route('customers.destroy', $customer))->assertRedirect(route('customers.index'));
        $this->assertModelExists($customer);
        $this->assertSame(1, $customer->profiles()->count());

        $this->switchTo('SHOP');
        $this->delete(route('customers.destroy', $customer));
        $this->assertModelMissing($customer);
    }

    public function test_viewer_cannot_change_customers(): void
    {
        $customer = $this->addCustomer();
        $this->customRole('SHOP', 'Viewer', ['customers.view']);
        $this->actingAs($this->userWith(['SHOP' => 'custom_viewer']));

        $this->get(route('customers.show', $customer))->assertOk()->assertDontSee('Remove');
        $this->get(route('customers.create'))->assertForbidden();
        $this->getJson(route('customers.lookup', ['email' => 'jane@example.com']))->assertForbidden();
        $this->put(route('customers.update', $customer), ['type' => 'individual', 'name' => 'X'])->assertForbidden();
        $this->post(route('customers.addresses.store', $customer), [])->assertForbidden();
    }
}
