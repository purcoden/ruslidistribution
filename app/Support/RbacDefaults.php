<?php

namespace App\Support;

/**
 * Izin bawaan role dari config/rbac.php, dan daftar izin yang sah.
 */
final class RbacDefaults
{
    /**
     * @return list<string> semua izin sah, bentuk "modul.aksi"
     */
    public static function allPermissions(): array
    {
        $actions = config('rbac.actions');
        $names = [];

        foreach (config('rbac.modules') as $module => [, $available]) {
            foreach (str_split($available) as $letter) {
                $names[] = "{$module}.{$actions[$letter]}";
            }
        }

        return $names;
    }

    /**
     * @return list<string>
     */
    public static function forRole(string $role): array
    {
        $actions = config('rbac.actions');
        $names = [];

        foreach (config('rbac.roles')[$role] ?? [] as $module => $letters) {
            foreach (str_split($letters) as $letter) {
                $names[] = "{$module}.{$actions[$letter]}";
            }
        }

        return $names;
    }
}
