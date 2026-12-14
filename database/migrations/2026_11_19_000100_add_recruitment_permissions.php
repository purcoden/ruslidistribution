<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /** Izin modul Rekrutmen untuk perusahaan yang sudah ada: Admin Group dan role HRD. Hanya menambah. */
    public function up(): void
    {
        $perm = config('permission.table_names.permissions');
        $roles = config('permission.table_names.roles');
        $pivot = config('permission.table_names.role_has_permissions');
        $actions = config('rbac.actions');
        $now = now();

        $ids = [];
        foreach (str_split(config('rbac.modules.recruitment')[1]) as $letter) {
            $name = 'recruitment.'.$actions[$letter];
            $ids[$name] = DB::table($perm)->where('name', $name)->where('guard_name', 'web')->value('id')
                ?? DB::table($perm)->insertGetId(['name' => $name, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
        }

        foreach (config('rbac.roles') as $roleName => $matrix) {
            foreach (DB::table($roles)->where('name', $roleName)->pluck('id') as $roleId) {
                foreach (str_split($matrix['recruitment'] ?? '') as $l) {
                    DB::table($pivot)->insertOrIgnore(['permission_id' => $ids['recruitment.'.$actions[$l]], 'role_id' => $roleId]);
                }
            }
        }

        // Role HRD yang sudah ada hanya dilengkapi izin rekrutmen; pengaturan lain milik admin tidak disentuh.
        $hrd = array_filter(config('rbac.custom_roles.custom_hrd')[2], fn ($p) => str_starts_with($p, 'recruitment.'));
        foreach (DB::table($roles)->where('name', 'custom_hrd')->pluck('id') as $roleId) {
            foreach ($hrd as $permission) {
                DB::table($pivot)->insertOrIgnore(['permission_id' => $ids[$permission], 'role_id' => $roleId]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void {}
};
