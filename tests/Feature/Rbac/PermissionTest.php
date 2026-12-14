<?php

namespace Tests\Feature\Rbac;

use App\Support\Enums\Role;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role as RoleModel;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class PermissionTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
    }

    public function test_every_company_gets_its_own_set_of_roles(): void
    {
        foreach (['BGT', 'BNX', 'TTL'] as $code) {
            $count = RoleModel::query()->where('company_id', $this->company($code)->id)->count();

            // Lima role bawaan + role kustom bawaan (Messenger, Leader Messenger, Akunting, Finance, HRD, GA).
            $this->assertSame(count(Role::cases()) + count(config('rbac.custom_roles')), $count, "Role {$code}");
        }
    }

    public function test_the_same_user_has_different_rights_per_company(): void
    {
        $user = $this->userWith(['BGT' => Role::Manager, 'BNX' => Role::Sales]);

        $inBgt = $this->context()->using($this->company('BGT'), fn () => $user->fresh()->can('quotations.approve'));
        $inBnx = $this->context()->using($this->company('BNX'), fn () => $user->fresh()->can('quotations.approve'));

        $this->assertTrue($inBgt);
        $this->assertFalse($inBnx);
    }

    public function test_default_matrix_matches_the_agreed_roles(): void
    {
        $sales = $this->userWith(['BGT' => Role::Sales]);
        $direksi = $this->userWith(['BGT' => Role::Direksi]);

        $this->context()->using($this->company('BGT'), function () use ($sales, $direksi) {
            $this->assertTrue($sales->fresh()->can('customers.create'));
            $this->assertFalse($sales->fresh()->can('customers.delete'));
            $this->assertFalse($sales->fresh()->can('audit_logs.view'));
            $this->assertTrue($direksi->fresh()->can('customers.view'));
            $this->assertFalse($direksi->fresh()->can('customers.update'));
        });
    }

    public function test_editing_a_role_in_one_company_does_not_leak_to_another(): void
    {
        $this->context()->using($this->company('BGT'), function () {
            RoleModel::findByName('sales', 'web')->givePermissionTo('quotations.approve');
        });

        $bgtSales = $this->userWith(['BGT' => Role::Sales]);
        $bnxSales = $this->userWith(['BNX' => Role::Sales]);

        $this->assertTrue($this->context()->using($this->company('BGT'), fn () => $bgtSales->fresh()->can('quotations.approve')));
        $this->assertFalse($this->context()->using($this->company('BNX'), fn () => $bnxSales->fresh()->can('quotations.approve')));
    }

    public function test_companies_page_requires_the_right_permission(): void
    {
        $manager = $this->userWith(['BGT' => Role::Manager]);
        $sales = $this->userWith(['BGT' => Role::Sales]);

        $this->actingAs($manager)->get('/companies')->assertOk();
        $this->actingAs($sales)->get('/companies')->assertForbidden();
    }

    public function test_seeding_again_does_not_overwrite_customised_roles(): void
    {
        $this->context()->using($this->company('BGT'), function () {
            RoleModel::findByName('sales', 'web')->revokePermissionTo('customers.create');
        });

        $this->seed(RolePermissionSeeder::class);

        $sales = $this->userWith(['BGT' => Role::Sales]);

        $this->assertFalse($this->context()->using($this->company('BGT'), fn () => $sales->fresh()->can('customers.create')));
    }
}
