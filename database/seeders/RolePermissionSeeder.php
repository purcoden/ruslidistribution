<?php

namespace Database\Seeders;

use App\Modules\Organization\Models\Company;
use App\Support\CompanyContext;
use App\Support\Enums\Role as BuiltinRole;
use App\Support\RbacDefaults;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Membuat izin (global) dan role bawaan (per perusahaan) dari config/rbac.php.
 *
 * Role bawaan yang sudah ada tidak ditimpa, sehingga perubahan lewat layar Role & izin aman dari
 * seeding ulang. Pengecualian: Administrator terkunci dan selalu memegang semua izin, termasuk izin
 * modul yang baru ditambahkan.
 */
class RolePermissionSeeder extends Seeder
{
    public function run(CompanyContext $context): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (RbacDefaults::allPermissions() as $name) {
            Permission::findOrCreate($name, 'web');
        }

        foreach (Company::query()->get() as $company) {
            $context->using($company, function (): void {
                foreach (array_keys(config('rbac.roles')) as $roleName) {
                    $role = Role::findOrCreate($roleName, 'web');

                    if ($roleName === BuiltinRole::Administrator->value) {
                        $role->syncPermissions(RbacDefaults::allPermissions());
                    } elseif ($role->wasRecentlyCreated) {
                        $role->syncPermissions(RbacDefaults::forRole($roleName));
                    }
                }
            });
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
