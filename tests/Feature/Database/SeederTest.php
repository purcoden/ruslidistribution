<?php

namespace Tests\Feature\Database;

use App\Models\User;
use App\Modules\Organization\Models\Company;
use App\Support\Enums\Role;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class SeederTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    public function test_seeds_three_companies_and_a_single_administrator_in_all_of_them(): void
    {
        config(['crm.seed_admin' => ['name' => 'Administrator', 'email' => 'Admin@Example.test', 'password' => 'Secret-Test-12345']]);

        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class); // aman dijalankan ulang

        $this->assertSame(['ANA Shop', 'ANA Food', 'ANA Furniture'], Company::query()->orderBy('id')->pluck('name')->all());
        $this->assertSame(1, User::query()->count());

        $admin = User::query()->firstOrFail();
        $this->assertSame('admin@example.test', $admin->email);
        $this->assertTrue(Hash::check('Secret-Test-12345', $admin->password));
        $this->assertFalse((bool) $admin->must_change_password);

        foreach (['SHOP', 'FOOD', 'FURN'] as $code) {
            $this->assertTrue($this->inCompany($code, fn () => $admin->unsetRelation('roles')->hasRole(Role::Administrator->value)), $code);
        }

        foreach (Company::all() as $company) {
            $this->assertFileExists(public_path($company->logo_path));
        }
    }

    public function test_without_an_admin_email_no_user_is_created(): void
    {
        config(['crm.seed_admin' => ['name' => 'Administrator', 'email' => null, 'password' => null]]);

        $this->seed(DatabaseSeeder::class);

        $this->assertSame(0, User::query()->count());
    }
}
