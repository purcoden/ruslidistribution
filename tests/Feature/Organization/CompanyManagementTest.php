<?php

namespace Tests\Feature\Organization;

use App\Models\User;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Company;
use App\Support\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class CompanyManagementTest extends TestCase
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

    private function profile(array $override = []): array
    {
        return $override + ['name' => 'PT Bina Global Transport', 'legal_name' => 'PT Bina Global Transport Tbk', 'quote_prefix' => 'QT/BGT2', 'min_margin_pct' => '12.5'];
    }

    public function test_admin_updates_the_active_company_profile_only(): void
    {
        $this->actingAs($this->admin())->put(route('companies.update'), $this->profile())->assertSessionHas('status', 'Profil perusahaan disimpan.');

        $bgt = Company::query()->where('code', 'BGT')->first();
        $this->assertSame('QT/BGT2', $bgt->quote_prefix);
        $this->assertSame('PT Bina Global Transport Tbk', $bgt->legal_name);
        $this->assertSame('12.50', $bgt->min_margin_pct);
        $this->assertNotSame('QT/BGT2', Company::query()->where('code', 'BNX')->value('quote_prefix'));
    }

    public function test_profile_validation(): void
    {
        $this->actingAs($this->admin());
        $bnxPrefix = Company::query()->where('code', 'BNX')->value('quote_prefix');

        $this->put(route('companies.update'), $this->profile(['name' => '']))->assertSessionHasErrors('name');
        $this->put(route('companies.update'), $this->profile(['quote_prefix' => 'bgt x']))->assertSessionHasErrors('quote_prefix');
        $this->put(route('companies.update'), $this->profile(['quote_prefix' => $bnxPrefix]))->assertSessionHasErrors('quote_prefix');
        $this->put(route('companies.update'), $this->profile(['min_margin_pct' => '101']))->assertSessionHasErrors('min_margin_pct');
        $this->put(route('companies.update'), $this->profile(['min_margin_pct' => 'abc']))->assertSessionHasErrors('min_margin_pct');
        $this->put(route('companies.update'), $this->profile(['quote_prefix' => Company::query()->where('code', 'BGT')->value('quote_prefix')]))->assertSessionHasNoErrors();
    }

    public function test_only_users_with_company_permissions_can_manage(): void
    {
        $manager = $this->userWith(['BGT' => [Role::Manager, 'JKT']]);   // hanya melihat
        $sales = $this->userWith(['BGT' => [Role::Sales, 'JKT']]);

        $this->actingAs($manager)->put(route('companies.update'), $this->profile())->assertForbidden();
        $this->post(route('companies.branches.store'), ['code' => 'BDG', 'name' => 'Bandung'])->assertForbidden();
        $this->actingAs($sales)->get(route('companies.index'))->assertForbidden();
        $this->actingAs($manager)->get(route('companies.index'))->assertOk()->assertDontSee('Simpan profil');
    }

    public function test_branches_are_added_validated_and_scoped_to_the_company(): void
    {
        $this->actingAs($this->admin());

        $this->post(route('companies.branches.store'), ['code' => 'BDG', 'name' => 'Bandung', 'lat' => '3.5952', 'lng' => '98.6722'])->assertSessionHas('status', 'Cabang Bandung ditambahkan.');
        $branch = $this->inCompany('BGT', fn () => Branch::query()->where('code', 'BDG')->first());
        $this->assertSame($this->company('BGT')->id, $branch->company_id);
        $this->assertTrue((bool) $branch->active);

        $this->post(route('companies.branches.store'), ['code' => 'BDG', 'name' => 'Duplikat'])->assertSessionHasErrors('code');
        $this->post(route('companies.branches.store'), ['code' => 'm', 'name' => 'X'])->assertSessionHasErrors('code');
        $this->post(route('companies.branches.store'), ['code' => 'BDX', 'name' => ''])->assertSessionHasErrors('name');
        $this->post(route('companies.branches.store'), ['code' => 'BDX', 'name' => 'Bandung 2', 'lat' => '-6.9'])->assertSessionHasErrors('lng');
        $this->post(route('companies.branches.store'), ['code' => 'BDX', 'name' => 'Bandung 2', 'lat' => '120', 'lng' => '107'])->assertSessionHasErrors('lat');

        // Kode yang sama boleh dipakai perusahaan lain.
        $this->actingAs($this->admin('BNX'))->post(route('companies.branches.store'), ['code' => 'BDG', 'name' => 'Bandung Binex'])->assertSessionHasNoErrors();
    }

    public function test_branch_can_be_renamed_and_deactivated_unless_users_still_work_there(): void
    {
        $admin = $this->admin();
        $this->userWith(['BGT' => [Role::Sales, 'SBY']]);
        $this->actingAs($admin)->post(route('companies.branches.store'), ['code' => 'BDG', 'name' => 'Bandung']);
        $mdn = $this->inCompany('BGT', fn () => Branch::query()->where('code', 'BDG')->first());
        $sby = $this->branchOf('BGT', 'SBY');

        $this->put(route('companies.branches.update', $mdn), ['name' => 'Bandung Kota'])->assertSessionHas('status', 'Cabang diperbarui.');
        $this->assertSame('Bandung Kota', $this->inCompany('BGT', fn () => $mdn->fresh()->name));
        $this->assertFalse((bool) $this->inCompany('BGT', fn () => $mdn->fresh()->active));

        $this->put(route('companies.branches.update', $sby), ['name' => 'Surabaya'])->assertSessionHasErrors('active');
        $this->assertTrue((bool) $this->inCompany('BGT', fn () => $sby->fresh()->active));

        $this->put(route('companies.branches.update', $sby), ['name' => 'Surabaya', 'active' => '1'])->assertSessionHasNoErrors();
        $this->put(route('companies.branches.update', $mdn), ['name' => ''])->assertSessionHasErrors('name');
    }

    public function test_branches_of_other_companies_cannot_be_touched(): void
    {
        $bnxBranch = $this->branchOf('BNX', 'JKT');

        $this->actingAs($this->admin())->put(route('companies.branches.update', $bnxBranch), ['name' => 'Peretas', 'active' => '1'])->assertNotFound();
        $this->assertNotSame('Peretas', $this->inCompany('BNX', fn () => $bnxBranch->fresh()->name));
    }

    public function test_access_matrix_lists_roles_per_company_for_companies_the_viewer_may_see(): void
    {
        $admin = $this->userWith(['BGT' => Role::AdminGroup, 'BNX' => Role::AdminGroup]);
        $this->userWith(['BGT' => [Role::Sales, 'JKT'], 'BNX' => [Role::Supervisor, 'JKT']], ['name' => 'Rina Dua Perusahaan']);

        $response = $this->actingAs($admin)->get(route('companies.index'))->assertOk()
            ->assertSee('Akses pengguna per perusahaan')->assertSee('Rina Dua Perusahaan')->assertSee('Sales Executive')->assertSee('Supervisor')
            ->assertSee('Siapa melihat apa')->assertSee('Aturan data antar perusahaan');

        $this->assertCount(2, $response->viewData('access')['companies']);

        // Viewer yang hanya ada di BGT tidak melihat BNX di matriks.
        $manager = $this->userWith(['BGT' => [Role::Manager, 'JKT']]);
        $this->actingAs($manager)->get(route('companies.index'))->assertOk()->assertViewHas('access', fn ($a) => $a['companies']->count() === 1);
    }
}
