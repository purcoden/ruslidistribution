<?php

namespace Tests\Feature\Hardening;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Organization\Models\CompanyUser;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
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

    private function admin(string $company = 'BGT'): User
    {
        return $this->userWith([$company => Role::AdminGroup]);
    }

    private function membership(User $user, string $company = 'BGT'): CompanyUser
    {
        return CompanyUser::query()->where('user_id', $user->id)->where('company_id', $this->company($company)->id)->firstOrFail();
    }

    private function newUser(array $override = []): array
    {
        return $override + ['name' => 'Rina Baru', 'email' => 'rina@contoh.test', 'role' => 'sales', 'branch_id' => $this->branchOf('BGT', 'JKT')->id];
    }

    public function test_admin_creates_an_account_with_a_one_time_temporary_password_that_must_be_changed(): void
    {
        $this->actingAs($this->admin());

        $res = $this->post(route('users.store'), $this->newUser(['email' => 'RINA@Contoh.test']));
        $res->assertRedirect(route('users.index'));
        $temp = session('temp_password');

        $user = User::query()->where('email', 'rina@contoh.test')->firstOrFail();
        $this->assertTrue(Hash::check($temp['password'], $user->password));
        $this->assertGreaterThanOrEqual(16, strlen($temp['password']));
        $this->assertTrue($user->must_change_password);
        $this->assertTrue($user->active);
        $this->assertSame(['sales'], $this->inCompany('BGT', fn () => $user->roles()->pluck('name')->all()));
        $this->assertSame($this->branchOf('BGT', 'JKT')->id, $this->membership($user)->branch_id);

        $this->get(route('users.index'))->assertSee('Kata sandi sementara untuk rina@contoh.test');
        $this->get(route('users.index'))->assertDontSee($temp['password']);   // tampil sekali saja
    }

    public function test_an_existing_account_from_another_company_is_added_without_touching_its_password(): void
    {
        $existing = $this->userWith(['BNX' => [Role::Sales, 'JKT']], ['email' => 'rina@contoh.test']);
        $hash = $existing->password;

        $this->actingAs($this->admin())->post(route('users.store'), $this->newUser())->assertRedirect()->assertSessionMissing('temp_password');

        $this->assertSame($hash, $existing->fresh()->password);
        $this->assertFalse($existing->fresh()->must_change_password);
        $this->assertSame(2, CompanyUser::query()->where('user_id', $existing->id)->count());
        $this->assertSame(['sales'], $this->inCompany('BGT', fn () => $existing->roles()->pluck('name')->all()));

        $this->post(route('users.store'), $this->newUser())->assertSessionHasErrors('email');
    }

    public function test_role_and_branch_rules(): void
    {
        $this->actingAs($this->admin());

        $this->post(route('users.store'), $this->newUser(['branch_id' => null]))->assertSessionHasErrors('branch_id');
        $this->post(route('users.store'), $this->newUser(['role' => 'supervisor', 'branch_id' => null]))->assertSessionHasErrors('branch_id');
        $this->post(route('users.store'), $this->newUser(['role' => 'raja']))->assertSessionHasErrors('role');
        $this->post(route('users.store'), $this->newUser(['email' => 'bukan-email']))->assertSessionHasErrors('email');
        $this->post(route('users.store'), $this->newUser(['branch_id' => $this->branchOf('BNX', 'JKT')->id]))->assertSessionHasErrors('branch_id');
        $this->assertSame(0, User::query()->where('email', 'rina@contoh.test')->count());

        $this->post(route('users.store'), $this->newUser(['email' => 'dir@contoh.test', 'role' => 'direksi']))->assertRedirect();
        $this->assertNull($this->membership(User::query()->where('email', 'dir@contoh.test')->first())->branch_id);
        $this->post(route('users.store'), $this->newUser(['email' => 'mgr@contoh.test', 'role' => 'manager', 'branch_id' => '']))->assertRedirect();
    }

    public function test_only_admin_group_can_manage_while_manager_and_direksi_can_only_view(): void
    {
        $sales = $this->userWith(['BGT' => [Role::Sales, 'JKT']]);
        $manager = $this->userWith(['BGT' => Role::Manager]);
        $direksi = $this->userWith(['BGT' => Role::Direksi]);
        $m = $this->membership($sales);

        foreach ([$manager, $direksi] as $viewer) {
            $this->actingAs($viewer)->get(route('users.index'))->assertOk()->assertDontSee('+ Tambah pengguna');
            $this->get(route('users.create'))->assertForbidden();
            $this->post(route('users.store'), $this->newUser())->assertForbidden();
            $this->get(route('users.edit', $m))->assertForbidden();
            $this->put(route('users.update', $m), ['name' => 'X', 'role' => 'sales'])->assertForbidden();
            $this->post(route('users.reset-password', $m))->assertForbidden();
        }

        $this->actingAs($sales)->get(route('users.index'))->assertForbidden();
    }

    public function test_update_changes_role_branch_and_active_flag(): void
    {
        $sales = $this->userWith(['BGT' => [Role::Sales, 'JKT']]);
        $m = $this->membership($sales);
        $this->actingAs($this->admin());

        $this->put(route('users.update', $m), ['name' => 'Nama Baru', 'phone' => '0812', 'role' => 'supervisor', 'branch_id' => $this->branchOf('BGT', 'SBY')->id, 'active' => '1'])->assertRedirect(route('users.index'));

        $this->assertSame('Nama Baru', $sales->fresh()->name);
        $this->assertSame(['supervisor'], $this->inCompany('BGT', fn () => $sales->fresh()->roles()->pluck('name')->all()));
        $this->assertSame($this->branchOf('BGT', 'SBY')->id, $m->fresh()->branch_id);

        $this->put(route('users.update', $m), ['name' => 'Nama Baru', 'role' => 'supervisor', 'branch_id' => $this->branchOf('BGT', 'SBY')->id]);
        $this->assertFalse($m->fresh()->active);
        $this->assertTrue($sales->fresh()->active);   // nonaktif hanya di perusahaan ini
    }

    public function test_admins_cannot_lock_themselves_out_or_remove_the_last_admin(): void
    {
        $admin = $this->admin();
        $m = $this->membership($admin);
        $this->actingAs($admin);

        $this->put(route('users.update', $m), ['name' => $admin->name, 'role' => 'sales', 'branch_id' => $this->branchOf('BGT', 'JKT')->id, 'active' => '1'])->assertSessionHasErrors('role');
        $this->put(route('users.update', $m), ['name' => $admin->name, 'role' => 'admin_group'])->assertSessionHasErrors('role');   // tidak mencentang aktif
        $this->post(route('users.reset-password', $m))->assertSessionHasErrors('status');

        // Admin kedua menghapus admin pertama: boleh selama masih ada admin aktif lain; admin terakhir tidak boleh.
        $second = $this->admin();
        $this->actingAs($second)->put(route('users.update', $m), ['name' => $admin->name, 'role' => 'manager', 'active' => '1'])->assertSessionHasNoErrors();
        $this->put(route('users.update', $this->membership($second)), ['name' => $second->name, 'role' => 'manager', 'active' => '1'])->assertSessionHasErrors('role');
    }

    public function test_last_admin_guard_also_blocks_deactivation_by_another_admin_only_when_none_remains(): void
    {
        $a = $this->admin();
        $b = $this->admin();
        $this->actingAs($a);

        $this->put(route('users.update', $this->membership($b)), ['name' => $b->name, 'role' => 'admin_group'])->assertSessionHasNoErrors();
        $this->assertFalse($this->membership($b)->active);
    }

    public function test_reset_password_issues_a_new_temp_password_and_kills_the_users_sessions(): void
    {
        config(['session.driver' => 'database']);
        $sales = $this->userWith(['BGT' => [Role::Sales, 'JKT']]);
        $old = $sales->password;
        DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $sales->id, 'ip_address' => '1.1.1.1', 'user_agent' => 'x', 'payload' => '', 'last_activity' => time()]);

        $this->actingAs($this->admin())->post(route('users.reset-password', $this->membership($sales)))->assertRedirect(route('users.index'));

        $fresh = $sales->fresh();
        $this->assertNotSame($old, $fresh->password);
        $this->assertTrue($fresh->must_change_password);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $sales->id)->count());
    }

    public function test_memberships_of_other_companies_are_unreachable(): void
    {
        $other = $this->userWith(['BNX' => [Role::Sales, 'JKT']]);
        $m = $this->membership($other, 'BNX');
        $this->actingAs($this->admin());

        $this->get(route('users.edit', $m))->assertNotFound();
        $this->put(route('users.update', $m), ['name' => 'Hack', 'role' => 'admin_group'])->assertNotFound();
        $this->post(route('users.reset-password', $m))->assertNotFound();
        $this->get(route('users.index'))->assertDontSee($other->email);
        $this->assertNotSame('Hack', $other->fresh()->name);
    }

    // ---- Kata sandi sendiri, akun nonaktif ----

    public function test_forced_password_change_blocks_everything_else_until_done(): void
    {
        $user = $this->userWith(['BGT' => [Role::Sales, 'JKT']]);
        $user->forceFill(['must_change_password' => true])->save();
        $this->actingAs($user);

        $this->get(route('dashboard'))->assertRedirect(route('account.password.edit'));
        $this->get(route('customers.index'))->assertRedirect(route('account.password.edit'));
        $this->get(route('account.password.edit'))->assertOk()->assertSee('bersifat sementara');

        $this->put(route('account.password.update'), ['current_password' => 'salah', 'password' => 'Sandi-Baru-Kuat-2026', 'password_confirmation' => 'Sandi-Baru-Kuat-2026'])->assertSessionHasErrors('current_password');
        $this->put(route('account.password.update'), ['current_password' => 'password', 'password' => 'pendek', 'password_confirmation' => 'pendek'])->assertSessionHasErrors('password');
        $this->put(route('account.password.update'), ['current_password' => 'password', 'password' => 'Sandi-Baru-Kuat-2026', 'password_confirmation' => 'beda'])->assertSessionHasErrors('password');
        $this->put(route('account.password.update'), ['current_password' => 'password', 'password' => 'password', 'password_confirmation' => 'password'])->assertSessionHasErrors('password');
        $this->assertTrue($user->fresh()->must_change_password);

        Password::defaults(fn () => Password::min(12)->mixedCase()->numbers());
        $this->put(route('account.password.update'), ['current_password' => 'password', 'password' => 'Sandi-Baru-Kuat-2026', 'password_confirmation' => 'Sandi-Baru-Kuat-2026'])->assertRedirect(route('dashboard'));

        $fresh = $user->fresh();
        $this->assertFalse($fresh->must_change_password);
        $this->assertTrue(Hash::check('Sandi-Baru-Kuat-2026', $fresh->password));
        $this->get(route('dashboard'))->assertOk();
    }

    public function test_deactivated_accounts_and_memberships_lose_access_immediately(): void
    {
        $user = $this->userWith(['BGT' => [Role::Sales, 'JKT']]);
        $this->actingAs($user)->get(route('dashboard'))->assertOk();

        $user->forceFill(['active' => false])->save();
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();

        $user->forceFill(['active' => true])->save();
        $this->membership($user)->forceFill(['active' => false])->save();
        $this->actingAs($user->fresh())->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_membership_changes_are_audited(): void
    {
        $sales = $this->userWith(['BGT' => [Role::Sales, 'JKT']]);
        $this->actingAs($this->admin())->put(route('users.update', $this->membership($sales)), ['name' => $sales->name, 'role' => 'sales', 'branch_id' => $this->branchOf('BGT', 'SBY')->id, 'active' => '1']);

        $this->assertSame(1, AuditLog::query()->withoutGlobalScopes()->where('auditable_type', CompanyUser::class)->where('action', 'updated')->count());
    }
}
