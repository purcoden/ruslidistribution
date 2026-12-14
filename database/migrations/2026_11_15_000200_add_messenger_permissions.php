<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Izin messenger untuk perusahaan yang sudah ada, plus role kustom "Messenger" (data milik sendiri). */
    public function up(): void
    {
        $perm = config('permission.table_names.permissions');
        $roles = config('permission.table_names.roles');
        $pivot = config('permission.table_names.role_has_permissions');
        $actions = config('rbac.actions');
        $now = now();

        $ids = [];
        foreach (str_split(config('rbac.modules.messenger')[1]) as $letter) {
            $name = 'messenger.'.$actions[$letter];
            $ids[$name] = DB::table($perm)->where('name', $name)->where('guard_name', 'web')->value('id')
                ?? DB::table($perm)->insertGetId(['name' => $name, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
        }

        foreach (config('rbac.roles') as $roleName => $matrix) {
            $letters = $matrix['messenger'] ?? null;

            if ($letters === null) {
                continue;
            }

            foreach (DB::table($roles)->where('name', $roleName)->pluck('id') as $roleId) {
                foreach (str_split($letters) as $l) {
                    DB::table($pivot)->insertOrIgnore(['permission_id' => $ids['messenger.'.$actions[$l]], 'role_id' => $roleId]);
                }
            }
        }

        foreach (DB::table('companies')->pluck('id') as $companyId) {
            $exists = DB::table($roles)->where('company_id', $companyId)->where('name', 'custom_messenger')->exists();

            if ($exists) {
                continue;
            }

            $roleId = DB::table($roles)->insertGetId([
                'name' => 'custom_messenger', 'guard_name' => 'web', 'company_id' => $companyId, 'label' => 'Messenger',
                'access_level' => 'own', 'is_custom' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);

            foreach (['messenger.view', 'messenger.update', 'notifications.view'] as $name) {
                $pid = DB::table($perm)->where('name', $name)->value('id');
                $pid && DB::table($pivot)->insertOrIgnore(['permission_id' => $pid, 'role_id' => $roleId]);
            }
        }
    }

    public function down(): void {}
};
