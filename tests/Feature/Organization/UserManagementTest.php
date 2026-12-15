<?php

namespace Tests\Feature\Organization;

use App\Models\User;
use App\Modules\Organization\Models\CompanyUser;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
    }

    private function membership(User $user, string $code): CompanyUser
    {
        return CompanyUser::query()->where('user_id', $user->id)->where('company_id', $this->company($code)->id)->firstOrFail();
    }

    public function test_admin_creates_a_user_in_several_companies_with_a_temporary_password(): void
    {
        $admin = $this->userWith(['SHOP' => Role::Administrator, 'FOOD' => Role::Administrator]);
        $this->customRole('SHOP', 'Cashier', ['dashboard.view']);
        $this->customRole('FOOD', 'Cashier', ['dashboard.view']);

        $this->actingAs($admin)->get('/admin-panel/users/create')->assertOk()->assertSee('ANA Food')->assertDontSee('Branch');

        $this->post('/admin-panel/users', [
            'name' => 'Budi', 'email' => 'Budi@Example.test', 'role' => 'custom_cashier',
            'companies' => [$this->company('SHOP')->id, $this->company('FOOD')->id],
        ])->assertRedirect('/admin-panel/users')->assertSessionHas('temp_password');

        $budi = User::query()->where('email', 'budi@example.test')->firstOrFail();
        $this->assertTrue($budi->must_change_password);
        $this->assertSame(2, $budi->memberships()->count());
        $this->assertSame(['custom_cashier'], $this->inCompany('FOOD', fn () => $budi->getRoleNames()->all()));
    }

    public function test_user_cannot_be_added_to_a_company_the_actor_does_not_manage(): void
    {
        $admin = $this->userWith(['SHOP' => Role::Administrator]);

        $this->actingAs($admin)->post('/admin-panel/users', [
            'name' => 'Budi', 'email' => 'budi@example.test', 'role' => Role::Administrator->value,
            'companies' => [$this->company('FURN')->id],
        ])->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'budi@example.test']);
    }

    public function test_unknown_role_and_missing_company_are_rejected(): void
    {
        $admin = $this->userWith(['SHOP' => Role::Administrator]);

        $this->actingAs($admin)->post('/admin-panel/users', ['name' => 'X', 'email' => 'x@example.test', 'role' => 'astronaut', 'companies' => [$this->company('SHOP')->id]])
            ->assertSessionHasErrors('role');
        $this->post('/admin-panel/users', ['name' => 'X', 'email' => 'x@example.test', 'role' => Role::Administrator->value])
            ->assertSessionHasErrors('companies');
    }

    public function test_admin_cannot_demote_or_deactivate_themselves(): void
    {
        $admin = $this->userWith(['SHOP' => Role::Administrator]);
        $this->customRole('SHOP', 'Cashier', ['dashboard.view']);

        $this->actingAs($admin)->put(route('users.update', $this->membership($admin, 'SHOP')), ['name' => $admin->name, 'role' => 'custom_cashier', 'active' => '1'])
            ->assertSessionHasErrors('role');
        $this->put(route('users.update', $this->membership($admin, 'SHOP')), ['name' => $admin->name, 'role' => Role::Administrator->value])
            ->assertSessionHasErrors('role');
    }

    public function test_the_last_active_administrator_cannot_be_removed(): void
    {
        $first = $this->userWith(['SHOP' => Role::Administrator]);
        $second = $this->userWith(['SHOP' => Role::Administrator]);
        $this->customRole('SHOP', 'Cashier', ['dashboard.view']);

        $this->actingAs($first)->put(route('users.update', $this->membership($second, 'SHOP')), ['name' => $second->name, 'role' => 'custom_cashier', 'active' => '1'])
            ->assertSessionHasNoErrors();

        // $first is now the only admin: nobody else can demote them, and they can't demote themselves.
        $this->put(route('users.update', $this->membership($first, 'SHOP')), ['name' => $first->name, 'role' => 'custom_cashier', 'active' => '1'])
            ->assertSessionHasErrors('role');
    }

    public function test_reset_password_issues_a_temporary_password_and_forces_a_change(): void
    {
        $admin = $this->userWith(['SHOP' => Role::Administrator]);
        $staff = $this->userWith(['SHOP' => Role::Administrator]);

        $this->actingAs($admin)->post(route('users.reset-password', $this->membership($staff, 'SHOP')))
            ->assertRedirect('/admin-panel/users')->assertSessionHas('temp_password');
        $this->assertTrue($staff->fresh()->must_change_password);

        $this->post(route('users.reset-password', $this->membership($admin, 'SHOP')))->assertSessionHasErrors('status');
    }

    public function test_memberships_of_other_companies_are_not_reachable(): void
    {
        $admin = $this->userWith(['SHOP' => Role::Administrator]);
        $other = $this->userWith(['FOOD' => Role::Administrator], ['name' => 'Food Person']);

        $this->actingAs($admin)->get('/admin-panel/users')->assertOk()->assertDontSee('Food Person');
        $this->get(route('users.edit', $this->membership($other, 'FOOD')))->assertNotFound();
        $this->post(route('users.reset-password', $this->membership($other, 'FOOD')))->assertNotFound();
    }

    public function test_extra_permissions_cannot_exceed_what_the_actor_holds(): void
    {
        $this->customRole('SHOP', 'Pengelola', ['users.view', 'users.create', 'users.update']);
        $this->customRole('SHOP', 'Cashier', []);
        $manager = $this->userWith(['SHOP' => 'custom_pengelola']);
        $staff = $this->userWith(['SHOP' => 'custom_cashier']);

        $this->actingAs($manager)->put(route('users.update', $this->membership($staff, 'SHOP')), [
            'name' => $staff->name, 'role' => 'custom_cashier', 'active' => '1',
            'extra_permissions' => ['users.view', 'companies.update'],
        ])->assertSessionHasNoErrors();

        $this->assertSame(['users.view'], $this->inCompany('SHOP', fn () => $staff->fresh()->getDirectPermissions()->pluck('name')->all()));
    }
}
