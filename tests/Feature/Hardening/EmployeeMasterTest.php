<?php

namespace Tests\Feature\Hardening;

use App\Models\User;
use App\Modules\Organization\Models\CompanyUser;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class EmployeeMasterTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTenants();
    }

    public function test_master_shows_only_the_simple_employee_fields_and_role_follows_the_position(): void
    {
        $admin = $this->userWith(['BGT' => Role::AdminGroup], ['phone' => '081200001111']);

        $this->actingAs($admin)->get(route('users.index'))->assertOk()
            ->assertSeeInOrder(['No.', 'Nama', 'Email', 'No. telepon', 'Perusahaan', 'Cabang', 'Jabatan'])->assertSee('081200001111')->assertSee('Admin Group');
        $this->get(route('users.create'))->assertOk()->assertSee('Jabatan')->assertSee('No. telepon')->assertDontSee('>Role<', false);

        $this->post(route('users.store'), ['name' => 'Wulan IT', 'email' => 'wulan@contoh.test', 'phone' => '0813', 'role' => 'custom_it_staff', 'branch_id' => $this->branchOf('BGT', 'JKT')->id])->assertSessionHasNoErrors();
        $user = User::query()->where('email', 'wulan@contoh.test')->firstOrFail();
        $this->assertSame(['custom_it_staff'], $this->inCompany('BGT', fn () => $user->fresh()->getRoleNames()->all()));
        $this->assertTrue($this->inCompany('BGT', fn () => $user->fresh()->can('tickets.update')));
        $this->assertSame('0813', $user->phone);
    }

    public function test_admin_of_several_companies_can_place_an_employee_in_another_company_but_not_in_one_they_do_not_manage(): void
    {
        $admin = $this->userWith(['BGT' => Role::AdminGroup, 'BNX' => Role::AdminGroup]);
        $this->actingAs($admin)->get(route('users.create'))->assertOk()->assertSee('name="company_id"', false);

        $bnx = $this->company('BNX');
        $this->post(route('users.store'), ['company_id' => $bnx->id, 'name' => 'Budi BNX', 'email' => 'budi@contoh.test', 'role' => 'sales', 'branch_id' => $this->branchOf('BNX', 'JKT')->id])->assertSessionHasNoErrors();
        $user = User::query()->where('email', 'budi@contoh.test')->firstOrFail();
        $this->assertSame([$bnx->id], $user->companies()->pluck('companies.id')->all());
        $this->assertSame(['sales'], $this->inCompany('BNX', fn () => $user->fresh()->getRoleNames()->all()));

        // Cabang milik perusahaan lain ditolak.
        $this->post(route('users.store'), ['company_id' => $bnx->id, 'name' => 'Cabang Salah', 'email' => 'salah@contoh.test', 'role' => 'sales', 'branch_id' => $this->branchOf('BGT', 'JKT')->id])->assertSessionHasErrors('branch_id');

        // Admin BGT saja tidak boleh menambah karyawan ke BNX.
        $bgtOnly = $this->userWith(['BGT' => Role::AdminGroup]);
        $this->actingAs($bgtOnly)->post(route('users.store'), ['company_id' => $bnx->id, 'name' => 'Ilegal', 'email' => 'ilegal@contoh.test', 'role' => 'sales', 'branch_id' => $this->branchOf('BNX', 'JKT')->id])->assertForbidden();
        $this->assertNull(User::query()->where('email', 'ilegal@contoh.test')->first());
    }

    public function test_one_employee_row_can_be_registered_in_several_companies_at_once(): void
    {
        $admin = $this->userWith(['BGT' => Role::AdminGroup, 'BNX' => Role::AdminGroup]);
        $this->actingAs($admin)->get(route('users.create'))->assertOk()->assertSee('name="companies[]"', false)->assertSee('company_branches[', false);

        $bgt = $this->company('BGT');
        $bnx = $this->company('BNX');

        // Cabang wajib untuk jabatan Sales di tiap perusahaan yang dicentang.
        $this->post(route('users.store'), ['companies' => [$bgt->id, $bnx->id], 'name' => 'Sari Dua PT', 'email' => 'sari@contoh.test', 'role' => 'sales', 'company_branches' => [$bgt->id => $this->branchOf('BGT', 'JKT')->id]])
            ->assertSessionHasErrors('company_branches.'.$bnx->id);
        $this->assertNull(User::query()->where('email', 'sari@contoh.test')->first());

        $this->post(route('users.store'), ['companies' => [$bgt->id, $bnx->id], 'name' => 'Sari Dua PT', 'email' => 'sari@contoh.test', 'phone' => '0811', 'role' => 'sales',
            'company_branches' => [$bgt->id => $this->branchOf('BGT', 'JKT')->id, $bnx->id => $this->branchOf('BNX', 'SBY')->id]])->assertSessionHasNoErrors();

        $user = User::query()->where('email', 'sari@contoh.test')->firstOrFail();
        $this->assertEqualsCanonicalizing([$bgt->id, $bnx->id], $user->companies()->pluck('companies.id')->all());
        $this->assertSame(['sales'], $this->inCompany('BGT', fn () => $user->fresh()->getRoleNames()->all()));
        $this->assertSame(['sales'], $this->inCompany('BNX', fn () => $user->fresh()->getRoleNames()->all()));
        $this->assertSame($this->branchOf('BNX', 'SBY')->id, $user->companies()->where('companies.id', $bnx->id)->first()->pivot->branch_id);
        $this->assertSame($this->branchOf('BGT', 'JKT')->id, $user->companies()->where('companies.id', $bgt->id)->first()->pivot->branch_id);

        // Mendaftarkan lagi ke perusahaan yang sama ditolak.
        $this->post(route('users.store'), ['companies' => [$bgt->id], 'name' => 'Sari', 'email' => 'sari@contoh.test', 'role' => 'sales', 'company_branches' => [$bgt->id => $this->branchOf('BGT', 'JKT')->id]])->assertSessionHasErrors('email');

        // Perusahaan yang tidak dikelola pembuatnya ditolak.
        $bgtOnly = $this->userWith(['BGT' => Role::AdminGroup]);
        $this->actingAs($bgtOnly)->post(route('users.store'), ['companies' => [$bgt->id, $bnx->id], 'name' => 'Ilegal', 'email' => 'ilegal2@contoh.test', 'role' => 'direksi'])->assertForbidden();
    }

    public function test_an_existing_employee_can_be_added_to_another_company_from_the_edit_form(): void
    {
        $admin = $this->userWith(['BGT' => Role::AdminGroup, 'BNX' => Role::AdminGroup]);
        $employee = $this->userWith(['BGT' => [Role::Sales, 'JKT']]);
        $membership = CompanyUser::query()->where('user_id', $employee->id)->firstOrFail();
        $bnx = $this->company('BNX');

        $this->actingAs($admin)->get(route('users.edit', $membership))->assertOk()->assertSee('Tambahkan juga ke perusahaan lain')->assertSee('name="add_companies[]"', false);

        $this->put(route('users.update', $membership), ['name' => $employee->name, 'role' => 'sales', 'branch_id' => $this->branchOf('BGT', 'JKT')->id, 'active' => 1,
            'add_companies' => [$bnx->id], 'company_branches' => [$bnx->id => $this->branchOf('BNX', 'JKT')->id]])->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing([$this->company('BGT')->id, $bnx->id], $employee->companies()->pluck('companies.id')->all());
        $this->assertSame(['sales'], $this->inCompany('BNX', fn () => $employee->fresh()->getRoleNames()->all()));
    }
}
