<?php

namespace Tests\Feature\Organization;

use App\Support\Enums\Role;
use App\Support\RbacDefaults;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role as RoleModel;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class RoleManagementTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
    }

    public function test_every_company_gets_a_locked_administrator_with_all_permissions(): void
    {
        foreach (['SHOP', 'FOOD', 'FURN'] as $code) {
            $names = $this->inCompany($code, fn () => RoleModel::findByName(Role::Administrator->value)->permissions->pluck('name')->sort()->values()->all());
            $this->assertSame(collect(RbacDefaults::allPermissions())->sort()->values()->all(), $names);
        }

        $admin = $this->userWith(['SHOP' => Role::Administrator]);
        $this->actingAs($admin)->put(route('roles.update', Role::Administrator->value), ['permissions' => []])->assertForbidden();
    }

    public function test_custom_role_lifecycle(): void
    {
        $admin = $this->userWith(['SHOP' => Role::Administrator]);

        $this->actingAs($admin)->get('/admin-panel/roles')->assertOk()->assertSee('Locked')->assertDontSee('Data scope');

        $this->post('/admin-panel/roles', ['label' => 'Warehouse Staff'])->assertRedirect('/admin-panel/roles');
        $role = $this->inCompany('SHOP', fn () => RoleModel::findByName('custom_warehouse_staff'));
        $this->assertTrue((bool) $role->is_custom);
        $this->assertSame('Warehouse Staff', $role->label);

        $this->post('/admin-panel/roles', ['label' => 'warehouse staff'])->assertSessionHasErrors('label');
        $this->post('/admin-panel/roles', ['label' => 'Administrator'])->assertSessionHasErrors('label');

        $this->put(route('roles.update', 'custom_warehouse_staff'), ['permissions' => ['dashboard.view', 'users.view', 'bogus.view']])->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing(['dashboard.view', 'users.view'], $this->inCompany('SHOP', fn () => $role->fresh()->permissions->pluck('name')->all()));

        // A custom role belongs only to the company it was created in.
        $this->assertFalse($this->inCompany('FOOD', fn () => RoleModel::query()->where('company_id', $this->company('FOOD')->id)->where('name', 'custom_warehouse_staff')->exists()));

        $member = $this->userWith(['SHOP' => 'custom_warehouse_staff']);
        $this->delete(route('roles.destroy', 'custom_warehouse_staff'))->assertSessionHasErrors('role');

        $member->memberships()->delete();
        $this->inCompany('SHOP', fn () => $member->syncRoles([]));
        $this->delete(route('roles.destroy', 'custom_warehouse_staff'))->assertRedirect('/admin-panel/roles');
        $this->assertNull(RoleModel::query()->where('name', 'custom_warehouse_staff')->first());
    }

    public function test_users_without_permission_cannot_manage_roles(): void
    {
        $this->customRole('SHOP', 'Pembaca', ['users.view']);
        $reader = $this->userWith(['SHOP' => 'custom_pembaca']);

        $this->actingAs($reader)->get('/admin-panel/roles')->assertOk()->assertDontSee('Create role');
        $this->post('/admin-panel/roles', ['label' => 'New Role'])->assertForbidden();
        $this->put(route('roles.update', 'custom_pembaca'), ['permissions' => ['users.update']])->assertForbidden();
    }
}
