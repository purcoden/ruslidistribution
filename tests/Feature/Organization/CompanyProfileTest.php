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

    public function test_companies_page_lists_the_users_companies_and_links_to_settings(): void
    {
        $admin = $this->userWith(['SHOP' => Role::Administrator, 'FOOD' => Role::Administrator]);

        $this->actingAs($admin)->get('/admin-panel/companies')->assertOk()
            ->assertSee('ANA Food')
            ->assertSee('ANA Shop settings')
            ->assertSee(route('settings.company'), false);
    }

    public function test_access_matrix_lists_roles_per_company(): void
    {
        $admin = $this->userWith(['SHOP' => Role::Administrator, 'FOOD' => Role::Administrator]);
        $this->customRole('FOOD', 'Cashier', ['dashboard.view']);
        $this->userWith(['SHOP' => Role::Administrator, 'FOOD' => 'custom_cashier'], ['name' => 'Rina Two Companies']);

        $this->actingAs($admin)->get('/admin-panel/companies')
            ->assertSee('Rina Two Companies')
            ->assertSee('Cashier')
            ->assertDontSee('ANA Furniture');
    }
}
