<?php

namespace App\Support;

/**
 * Default role permissions from config/rbac.php, and the list of valid permissions.
 */
final class RbacDefaults
{
    /**
     * @return list<string> every valid permission, as "module.action"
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
     * Actions used by at least one module, for the permission matrix columns.
     *
     * @return array<string, string> letter => action name
     */
    public static function actionsInUse(): array
    {
        $used = implode('', array_column(config('rbac.modules'), 1));

        return array_filter(config('rbac.actions'), fn (string $letter) => str_contains($used, $letter), ARRAY_FILTER_USE_KEY);
    }

    /**
     * Readable permission name, e.g. "Users & Roles: create".
     */
    public static function label(string $permission): string
    {
        [$module, $action] = array_pad(explode('.', $permission, 2), 2, '');

        return (config('rbac.modules')[$module][0] ?? $module).': '.$action;
    }

    /**
     * @param  list<string>  $added
     * @param  list<string>  $removed
     */
    public static function describeChange(array $added, array $removed): string
    {
        $parts = [];

        if ($added !== []) {
            $parts[] = 'added '.implode(', ', array_map(self::label(...), $added));
        }

        if ($removed !== []) {
            $parts[] = 'removed '.implode(', ', array_map(self::label(...), $removed));
        }

        return implode('; ', $parts);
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
