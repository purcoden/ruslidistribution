<?php

namespace Tests\Feature\Purchasing;

use App\Modules\Purchasing\Models\Supplier;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class SupplierTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
    }

    public function test_admin_adds_a_local_supplier_with_an_automatic_code(): void
    {
        $this->actingAs($this->userWith(['FOOD' => Role::Administrator]));

        $this->get(route('suppliers.create'))->assertOk()->assertSee('S0001');
        $this->post(route('suppliers.store'), [
            'name' => 'Golden Grains Pty Ltd', 'country' => 'AU', 'currency' => 'AUD', 'abn' => '51 824 753 556',
            'email' => 'orders@example.com', 'state' => 'NSW', 'postcode' => '2000', 'payment_terms_days' => '30',
        ])->assertRedirect(route('suppliers.index'))->assertSessionHasNoErrors();

        $supplier = Supplier::query()->sole();
        $this->assertSame('S0001', $supplier->code);
        $this->assertSame('51824753556', $supplier->abn);
        $this->assertSame($this->company('FOOD')->id, $supplier->company_id);
        $this->assertTrue($supplier->active);
        $this->get(route('suppliers.index'))->assertOk()->assertSee('Golden Grains Pty Ltd');
    }

    public function test_local_and_overseas_rules(): void
    {
        $this->actingAs($this->userWith(['FOOD' => Role::Administrator]));
        $base = ['name' => 'X', 'currency' => 'AUD', 'payment_terms_days' => '0'];

        $this->post(route('suppliers.store'), $base + ['country' => 'AU', 'abn' => '12 345 678 901'])->assertSessionHasErrors('abn');
        $this->post(route('suppliers.store'), $base + ['country' => 'AU', 'postcode' => '20000'])->assertSessionHasErrors('postcode');
        $this->post(route('suppliers.store'), $base + ['country' => 'ID', 'abn' => '51 824 753 556'])->assertSessionHasErrors('abn');
        $this->post(route('suppliers.store'), $base + ['country' => 'XX'])->assertSessionHasErrors('country');

        $this->post(route('suppliers.store'), $base + ['country' => 'ID', 'currency' => 'IDR', 'state' => 'Jawa Timur', 'postcode' => '60111'])->assertSessionHasNoErrors();
        $this->assertSame('Indonesia', Supplier::query()->sole()->countryName());
    }

    public function test_codes_are_unique_per_company_and_suppliers_are_scoped(): void
    {
        $this->actingAs($this->userWith(['SHOP' => Role::Administrator, 'FOOD' => Role::Administrator]));
        $base = ['name' => 'X', 'country' => 'AU', 'currency' => 'AUD', 'payment_terms_days' => '7', 'code' => 'ABC'];

        $this->post(route('suppliers.store'), $base)->assertSessionHasNoErrors();
        $this->post(route('suppliers.store'), $base)->assertSessionHasErrors('code');
        $shopSupplier = Supplier::query()->sole();

        $this->post(route('company.switch'), ['company_id' => $this->company('FOOD')->id]);
        $this->post(route('suppliers.store'), $base)->assertSessionHasNoErrors();
        $this->get(route('suppliers.edit', $shopSupplier))->assertNotFound();
        $this->put(route('suppliers.update', $shopSupplier), $base + ['name' => 'Hijack'])->assertNotFound();
    }

    public function test_deactivating_a_supplier_is_logged(): void
    {
        $this->actingAs($this->userWith(['FOOD' => Role::Administrator]));
        $this->post(route('suppliers.store'), ['name' => 'Golden Grains', 'country' => 'AU', 'currency' => 'AUD', 'payment_terms_days' => '30']);
        $supplier = Supplier::query()->sole();

        $this->put(route('suppliers.update', $supplier), ['name' => 'Golden Grains', 'country' => 'AU', 'currency' => 'AUD', 'payment_terms_days' => '14', 'active' => '0'])
            ->assertSessionHasNoErrors();

        $this->assertFalse($supplier->refresh()->active);
        $this->assertSame(14, $supplier->payment_terms_days);
        $this->assertDatabaseHas('activity_logs', ['description' => 'Updated supplier Golden Grains: payment terms (days) ‘30’ → ‘14’; active ‘yes’ → ‘no’.']);
        $this->assertSame(0, $this->get(route('suppliers.index'))->viewData('suppliers')->total());
    }
}
