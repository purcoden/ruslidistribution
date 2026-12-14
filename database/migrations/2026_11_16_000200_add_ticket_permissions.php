<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /** Izin tiket IT untuk perusahaan yang sudah ada; role Staff IT dan Leader IT; HRD/GA mendapat izin laporan. Hanya menambah. */
    public function up(): void
    {
        $perm = config('permission.table_names.permissions');
        $roles = config('permission.table_names.roles');
        $pivot = config('permission.table_names.role_has_permissions');
        $actions = config('rbac.actions');
        $now = now();

        $ids = [];
        foreach (str_split(config('rbac.modules.tickets')[1]) as $letter) {
            $name = 'tickets.'.$actions[$letter];
            $ids[$name] = DB::table($perm)->where('name', $name)->where('guard_name', 'web')->value('id')
                ?? DB::table($perm)->insertGetId(['name' => $name, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
        }

        foreach (config('rbac.roles') as $roleName => $matrix) {
            foreach (DB::table($roles)->where('name', $roleName)->pluck('id') as $roleId) {
                foreach (str_split($matrix['tickets'] ?? '') as $l) {
                    DB::table($pivot)->insertOrIgnore(['permission_id' => $ids['tickets.'.$actions[$l]], 'role_id' => $roleId]);
                }
            }
        }

        foreach (DB::table('companies')->pluck('id') as $companyId) {
            foreach (config('rbac.custom_roles') as $name => [$label, $level, $permissions]) {
                $roleId = DB::table($roles)->where('company_id', $companyId)->where('name', $name)->value('id');

                if ($roleId === null) {
                    $roleId = DB::table($roles)->insertGetId(['name' => $name, 'guard_name' => 'web', 'company_id' => $companyId, 'label' => $label, 'access_level' => $level, 'is_custom' => true, 'created_at' => $now, 'updated_at' => $now]);
                    $missing = $permissions;
                } else {
                    // Role yang sudah ada hanya dilengkapi izin tiket; pengaturan lain milik admin tidak disentuh.
                    $missing = array_filter($permissions, fn ($p) => str_starts_with($p, 'tickets.'));
                }

                foreach ($missing as $permission) {
                    $id = DB::table($perm)->where('name', $permission)->value('id');
                    $id && DB::table($pivot)->insertOrIgnore(['permission_id' => $id, 'role_id' => $roleId]);
                }
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void {}
};
