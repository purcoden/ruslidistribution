<?php

namespace Tests\Feature\Organization;

use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class CompanyProfileTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
    }

    public function test_there_are_no_branches_anymore(): void
    {
        $this->assertFalse(Schema::hasTable('branches'));
        $this->assertFalse(Schema::hasColumn('company_users', 'branch_id'));
        $this->assertFalse(Schema::hasColumn('roles', 'access_level'));
    }

    public function test_admin_updates_only_the_active_company(): void
    {
        $admin = $this->userWith(['SHOP' => Role::Administrator, 'FOOD' => Role::Administrator]);

        $this->actingAs($admin)->get('/companies')->assertOk()->assertSee('ANA Shop profile')->assertSee('ANA Food');

        $this->put(route('companies.update'), ['name' => 'ANA Shop Hornsby', 'legal_name' => ''])
            ->assertRedirect(route('companies.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame('ANA Shop Hornsby', $this->company('SHOP')->name);
        $this->assertNull($this->company('SHOP')->legal_name);
        $this->assertSame('ANA Food', $this->company('FOOD')->name);

        $this->put(route('companies.update'), ['name' => ''])->assertSessionHasErrors('name');
    }

    public function test_viewer_without_update_permission_cannot_change_the_profile(): void
    {
        $this->customRole('SHOP', 'Viewer', ['companies.view']);
        $viewer = $this->userWith(['SHOP' => 'custom_viewer']);

        $this->actingAs($viewer)->get('/companies')->assertOk()->assertDontSee('Save profile');
        $this->put(route('companies.update'), ['name' => 'Diretas'])->assertForbidden();
        $this->assertSame('ANA Shop', $this->company('SHOP')->name);
    }

    public function test_access_matrix_lists_roles_per_company(): void
    {
        $admin = $this->userWith(['SHOP' => Role::Administrator, 'FOOD' => Role::Administrator]);
        $this->customRole('FOOD', 'Cashier', ['dashboard.view']);
        $this->userWith(['SHOP' => Role::Administrator, 'FOOD' => 'custom_cashier'], ['name' => 'Rina Two Companies']);

        $this->actingAs($admin)->get('/companies')
            ->assertSee('Rina Two Companies')
            ->assertSee('Cashier')
            ->assertDontSee('<th class="py-2 pr-3">ANA Furniture</th>', false);
    }
}
