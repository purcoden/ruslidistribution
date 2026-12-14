<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Role Leader Messenger, Akunting, Finance, HRD, dan GA untuk perusahaan yang sudah ada. */
    public function up(): void
    {
        $perm = config('permission.table_names.permissions');
        $roles = config('permission.table_names.roles');
        $pivot = config('permission.table_names.role_has_permissions');
        $now = now();

        foreach (DB::table('companies')->pluck('id') as $companyId) {
            foreach (config('rbac.custom_roles') as $name => [$label, $level, $permissions]) {
                if (DB::table($roles)->where('company_id', $companyId)->where('name', $name)->exists()) {
                    continue;
                }

                $roleId = DB::table($roles)->insertGetId(['name' => $name, 'guard_name' => 'web', 'company_id' => $companyId, 'label' => $label, 'access_level' => $level, 'is_custom' => true, 'created_at' => $now, 'updated_at' => $now]);

                foreach ($permissions as $permission) {
                    $id = DB::table($perm)->where('name', $permission)->value('id');
                    $id && DB::table($pivot)->insertOrIgnore(['permission_id' => $id, 'role_id' => $roleId]);
                }
            }
        }
    }

    public function down(): void {}
};
