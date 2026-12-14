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
     * Aksi yang dipakai minimal satu modul, untuk kolom matriks izin.
     *
     * @return array<string, string> singkatan => nama aksi
     */
    public static function actionsInUse(): array
    {
        $used = implode('', array_column(config('rbac.modules'), 1));

        return array_filter(config('rbac.actions'), fn (string $letter) => str_contains($used, $letter), ARRAY_FILTER_USE_KEY);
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
