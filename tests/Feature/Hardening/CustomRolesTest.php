<?php

namespace Tests\Feature\Hardening;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Customers\Models\Customer;
use App\Modules\Organization\Models\CompanyUser;
use App\Modules\Organization\Support\Access;
use App\Modules\Organization\Support\AccessLevel;
use App\Support\Enums\Role;
use App\Support\RbacDefaults;
use App\Support\RoleCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role as RoleModel;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class CustomRolesTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
    }

    private function admin(string $company = 'BGT'): User
    {
        return $this->userWith([$company => Role::AdminGroup]);
    }

    private function makeRole(string $label = 'Pricing', string $level = 'own', array $extra = []): void
    {
        $this->post(route('roles.store'), ['label' => $label, 'access_level' => $level] + $extra)->assertSessionHasNoErrors();
        RoleCatalog::flush();
    }

    private function setPermissions(string $role, array $names): void
    {
        $this->put(route('roles.update', $role), ['permissions' => $names])->assertSessionHasNoErrors();
    }

    private function addUser(string $role, string $email = 'pricing@contoh.test', array $extra = []): User
    {
        $this->post(route('users.store'), ['name' => 'Orang Baru', 'email' => $email, 'role' => $role, 'branch_id' => $this->branchOf('BGT', 'JKT')->id] + $extra)->assertSessionHasNoErrors();
        RoleCatalog::flush();

        $user = User::query()->where('email', $email)->firstOrFail();
        $user->forceFill(['must_change_password' => false])->save();

        return $user;
    }

    /** Akun baru punya kata sandi acak: mulai sesi baru agar AuthenticateSession tidak menganggap hash berbeda. */
    private function asUser(User $user): static
    {
        $this->flushSession();

        return $this->actingAs($user);
    }

    private function level(User $u): AccessLevel
    {
        return $this->inCompany('BGT', fn () => app(Access::class)->levelFor($u->fresh()));
    }

    // ---- Role kustom ----

    public function test_admin_creates_a_custom_role_copying_permissions_from_another(): void
    {
        $this->actingAs($this->admin());
        $this->makeRole('Pricing Team', 'branch', ['copy_from' => 'sales']);

        $role = RoleModel::query()->where('name', 'custom_pricing_team')->where('company_id', $this->company('BGT')->id)->firstOrFail();
        $this->assertTrue((bool) $role->is_custom);
        $this->assertSame('Pricing Team', $role->label);
        $this->assertSame('branch', $role->access_level);
        $this->assertEqualsCanonicalizing(RbacDefaults::forRole('sales'), $role->permissions->pluck('name')->all());
        $this->assertNull(RoleModel::query()->where('name', 'custom_pricing_team')->where('company_id', $this->company('BNX')->id)->first());   // per perusahaan

        $this->get(route('roles.index'))->assertSee('Pricing Team')->assertSee('Kustom');
    }

    public function test_role_creation_is_validated_and_names_cannot_clash(): void
    {
        $this->actingAs($this->admin());

        $this->post(route('roles.store'), ['label' => '', 'access_level' => 'own'])->assertSessionHasErrors('label');
        $this->post(route('roles.store'), ['label' => 'Ab', 'access_level' => 'own'])->assertSessionHasErrors('label');
        $this->post(route('roles.store'), ['label' => 'Procurement', 'access_level' => 'superuser'])->assertSessionHasErrors('access_level');
        $this->post(route('roles.store'), ['label' => 'Supervisor', 'access_level' => 'own'])->assertSessionHasErrors('label');
        $this->post(route('roles.store'), ['label' => '!!!', 'access_level' => 'own'])->assertSessionHasErrors('label');
        $this->post(route('roles.store'), ['label' => 'Procurement', 'access_level' => 'own', 'copy_from' => 'admin_group'])->assertSessionHasErrors('copy_from');
        $this->post(route('roles.store'), ['label' => 'Procurement', 'access_level' => 'own', 'copy_from' => 'tidak_ada'])->assertSessionHasErrors('copy_from');

        $this->makeRole('Procurement');
        $this->post(route('roles.store'), ['label' => 'procurement', 'access_level' => 'own'])->assertSessionHasErrors('label');
    }

    public function test_only_users_who_may_update_users_can_create_or_delete_roles(): void
    {
        $manager = $this->userWith(['BGT' => [Role::Manager, 'JKT']]);

        $this->actingAs($manager)->post(route('roles.store'), ['label' => 'Procurement', 'access_level' => 'own'])->assertForbidden();
        $this->actingAs($this->admin())->post(route('roles.store'), ['label' => 'Procurement', 'access_level' => 'own']);
        $this->actingAs($manager)->delete(route('roles.destroy', 'custom_procurement'))->assertForbidden();
    }

    public function test_a_custom_role_grants_exactly_its_permissions_and_its_scope(): void
    {
        $this->actingAs($this->admin());
        $this->makeRole('Pricing', 'own');
        $this->setPermissions('custom_pricing', ['customers.view', 'rate_inquiries.view', 'rate_inquiries.update']);
        $pricing = $this->addUser('custom_pricing');

        $this->assertSame(AccessLevel::Own, $this->level($pricing));
        $this->assertSame(['Pricing'], $this->inCompany('BGT', fn () => $pricing->fresh()->getRoleNames()->map(fn ($r) => RoleCatalog::label($r))->all()));
        $this->asUser($pricing)->get(route('rate-inquiries.index'))->assertOk();
        $this->get(route('quotations.index'))->assertForbidden();
        $this->get(route('campaigns.index'))->assertForbidden();
    }

    public function test_custom_scope_decides_which_customers_are_visible(): void
    {
        $this->actingAs($this->admin());
        $this->makeRole('Lihat Semua', 'all');
        $this->makeRole('Lihat Sendiri', 'own');
        $this->setPermissions('custom_lihat_semua', ['customers.view']);
        $this->setPermissions('custom_lihat_sendiri', ['customers.view']);

        $owner = $this->userWith(['BGT' => [Role::Sales, 'SBY']]);
        $this->inCompany('BGT', fn () => Customer::factory()->create(['name' => 'PT Milik Orang Lain', 'owner_id' => $owner->id, 'branch_id' => $this->branchOf('BGT', 'SBY')->id]));

        $all = $this->addUser('custom_lihat_semua', 'semua@contoh.test');
        $own = $this->addUser('custom_lihat_sendiri', 'sendiri@contoh.test');

        $this->assertSame(AccessLevel::All, $this->level($all));
        $this->asUser($all)->get(route('customers.index'))->assertSee('PT Milik Orang Lain');
        $this->asUser($own)->get(route('customers.index'))->assertDontSee('PT Milik Orang Lain');
    }

    public function test_branch_is_required_for_non_all_custom_roles_and_dropped_for_all(): void
    {
        $this->actingAs($this->admin());
        $this->makeRole('Cabang Saja', 'branch');
        $this->makeRole('Pusat', 'all');

        $this->post(route('users.store'), ['name' => 'X', 'email' => 'x@contoh.test', 'role' => 'custom_cabang_saja'])->assertSessionHasErrors('branch_id');

        $pusat = $this->addUser('custom_pusat', 'pusat@contoh.test');
        $this->assertNull(CompanyUser::query()->where('user_id', $pusat->id)->first()->branch_id);       // branch_id dikirim tetapi dibuang
    }

    public function test_unknown_or_foreign_roles_are_rejected_for_users(): void
    {
        $this->actingAs($this->admin('BNX'));
        $this->post(route('roles.store'), ['label' => 'Rahasia BNX', 'access_level' => 'all']);
        RoleCatalog::flush();

        $this->actingAs($this->admin('BGT'));
        $payload = ['name' => 'X', 'email' => 'x@contoh.test', 'branch_id' => $this->branchOf('BGT', 'JKT')->id];
        $this->post(route('users.store'), $payload + ['role' => 'custom_rahasia_bnx'])->assertSessionHasErrors('role');
        $this->post(route('users.store'), $payload + ['role' => 'super_admin'])->assertSessionHasErrors('role');
    }

    public function test_roles_in_use_cannot_be_deleted_but_free_ones_can_and_builtins_never(): void
    {
        $this->actingAs($this->admin());
        $this->makeRole('Pricing');
        $user = $this->addUser('custom_pricing');

        $this->delete(route('roles.destroy', 'custom_pricing'))->assertSessionHasErrors('role');
        $this->assertNotNull(RoleModel::query()->where('name', 'custom_pricing')->first());

        $this->actingAs($this->admin());
        $this->put(route('users.update', CompanyUser::query()->where('user_id', $user->id)->first()), ['name' => 'Orang Baru', 'role' => 'sales', 'branch_id' => $this->branchOf('BGT', 'JKT')->id, 'active' => '1']);
        $this->delete(route('roles.destroy', 'custom_pricing'))->assertSessionHas('status');
        $this->assertNull(RoleModel::query()->where('name', 'custom_pricing')->first());

        $this->delete(route('roles.destroy', 'sales'))->assertForbidden();
        $this->delete(route('roles.destroy', 'admin_group'))->assertForbidden();
    }

    public function test_custom_roles_have_no_default_to_reset_to(): void
    {
        $this->actingAs($this->admin());
        $this->makeRole('Pricing');

        $this->post(route('roles.reset', 'custom_pricing'))->assertForbidden();
    }

    // ---- Izin khusus ----

    public function test_extra_permissions_are_added_on_top_of_the_role_and_audited(): void
    {
        $this->actingAs($this->admin());
        $sales = $this->userWith(['BGT' => [Role::Sales, 'JKT']]);
        $membership = CompanyUser::query()->where('user_id', $sales->id)->first();
        $base = ['name' => $sales->name, 'role' => 'sales', 'branch_id' => $this->branchOf('BGT', 'JKT')->id, 'active' => '1'];

        $this->assertFalse($this->inCompany('BGT', fn () => $sales->fresh()->can('reports.export')));

        // customers.view sudah ikut role: tidak disimpan ganda.
        $this->put(route('users.update', $membership), $base + ['extra_permissions' => ['reports.export', 'customers.view']])->assertSessionHasNoErrors();

        $this->assertTrue($this->inCompany('BGT', fn () => $sales->fresh()->can('reports.export')));
        $this->assertSame(['reports.export'], $this->inCompany('BGT', fn () => $sales->fresh()->getDirectPermissions()->pluck('name')->all()));
        $this->assertSame(1, AuditLog::query()->withoutGlobalScopes()->where('action', 'extra_permissions_changed')->count());

        $this->get(route('users.edit', $membership))->assertOk()->assertSee('Izin khusus')->assertSee('reports.export', false);

        // Dicabut kembali, dan tidak menimpa izin role.
        $this->put(route('users.update', $membership), $base)->assertSessionHasNoErrors();
        $this->assertFalse($this->inCompany('BGT', fn () => $sales->fresh()->can('reports.export')));
        $this->assertTrue($this->inCompany('BGT', fn () => $sales->fresh()->can('customers.view')));
        $this->assertSame(2, AuditLog::query()->withoutGlobalScopes()->where('action', 'extra_permissions_changed')->count());
    }

    public function test_extra_permissions_are_per_company_and_invalid_names_are_rejected(): void
    {
        $this->actingAs($this->admin());
        $sales = $this->userWith(['BGT' => [Role::Sales, 'JKT'], 'BNX' => [Role::Sales, 'JKT']]);
        $membership = CompanyUser::query()->where('user_id', $sales->id)->where('company_id', $this->company('BGT')->id)->first();
        $base = ['name' => $sales->name, 'role' => 'sales', 'branch_id' => $this->branchOf('BGT', 'JKT')->id, 'active' => '1'];

        $this->put(route('users.update', $membership), $base + ['extra_permissions' => ['reports.export']]);
        $this->put(route('users.update', $membership), $base + ['extra_permissions' => ['dewa.mode']])->assertSessionHasErrors('extra_permissions.0');

        $this->assertTrue($this->inCompany('BGT', fn () => $sales->fresh()->can('reports.export')));
        $this->assertFalse($this->inCompany('BNX', fn () => $sales->fresh()->can('reports.export')));
    }

    public function test_you_cannot_grant_permissions_you_do_not_have_and_existing_ones_are_left_alone(): void
    {
        $this->actingAs($this->admin());
        $this->makeRole('Admin HR', 'all');
        $this->setPermissions('custom_admin_hr', ['users.view', 'users.create', 'users.update', 'reports.view']);
        $hr = $this->addUser('custom_admin_hr', 'hr@contoh.test');

        $sales = $this->userWith(['BGT' => [Role::Sales, 'JKT']]);
        $membership = CompanyUser::query()->where('user_id', $sales->id)->first();
        $base = ['name' => $sales->name, 'role' => 'sales', 'branch_id' => $this->branchOf('BGT', 'JKT')->id, 'active' => '1'];

        // Admin memberi targets.update (HR tidak punya izin itu).
        $this->put(route('users.update', $membership), $base + ['extra_permissions' => ['targets.update']]);
        RoleCatalog::flush();

        // HR mencoba menambah campaigns.approve (tidak dimiliki) dan reports.export (tidak dimiliki) lalu menyimpan.
        $this->asUser($hr)->put(route('users.update', $membership), $base + ['extra_permissions' => ['campaigns.approve', 'reports.view']])->assertSessionHasNoErrors();

        $direct = $this->inCompany('BGT', fn () => $sales->fresh()->getDirectPermissions()->pluck('name')->sort()->values()->all());
        $this->assertContains('targets.update', $direct);        // milik admin: dibiarkan
        $this->assertNotContains('campaigns.approve', $direct);  // tidak boleh dinaikkan oleh HR
    }

    public function test_cannot_change_own_role_to_a_custom_one(): void
    {
        $this->actingAs($admin = $this->admin());
        $this->makeRole('Pricing');

        $this->put(route('users.update', CompanyUser::query()->where('user_id', $admin->id)->first()), ['name' => $admin->name, 'role' => 'custom_pricing', 'active' => '1'])->assertSessionHasErrors('role');
    }

    public function test_user_pages_render_custom_role_labels(): void
    {
        $this->actingAs($this->admin());
        $this->makeRole('Pricing Team');
        $this->addUser('custom_pricing_team');

        $this->get(route('users.index'))->assertOk()->assertSee('Pricing Team');
        $this->get(route('users.create'))->assertOk()->assertSee('Pricing Team')->assertSee('Izin khusus');
    }
}
