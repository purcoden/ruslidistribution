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
 * Creates permissions (global) and built-in roles (per company) from config/rbac.php.
 *
 * Existing built-in roles aren't overwritten, so changes made on the Roles & permissions screen survive
 * re-seeding. The exception is Administrator, which is locked and always holds every permission,
 * including those of newly added modules.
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
