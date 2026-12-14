<?php

namespace Database\Seeders;

use App\Modules\Organization\Models\Company;
use App\Support\CompanyContext;
use App\Support\RbacDefaults;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Membuat izin (global) dan role (per perusahaan) dari config/rbac.php.
 *
 * Role yang sudah ada tidak ditimpa, sehingga perubahan yang dibuat admin lewat
 * layar Role & Permission aman dari seeding ulang.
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
                foreach (config('rbac.roles') as $roleName => $matrix) {
                    $role = Role::findOrCreate($roleName, 'web');

                    if (! $role->wasRecentlyCreated) {
                        continue;
                    }

                    $role->syncPermissions($this->permissionsFor($matrix));
                }

                // Role kustom bawaan (Messenger, Leader Messenger, Akunting, Finance, HRD, GA).
                foreach (config('rbac.custom_roles') as $name => [$label, $level, $permissions]) {
                    $custom = Role::findOrCreate($name, 'web');

                    if ($custom->wasRecentlyCreated) {
                        $custom->forceFill(['label' => $label, 'access_level' => $level, 'is_custom' => true])->save();
                        $custom->syncPermissions($permissions);
                    }
                }
            });
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * @param  array<string, string>  $matrix
     * @return list<string>
     */
    private function permissionsFor(array $matrix): array
    {
        $actions = config('rbac.actions');
        $names = [];

        foreach ($matrix as $module => $letters) {
            foreach (str_split($letters) as $letter) {
                $names[] = "{$module}.{$actions[$letter]}";
            }
        }

        return $names;
    }
}
