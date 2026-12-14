<?php

namespace App\Support;

use App\Support\Enums\Role;
use Illuminate\Support\Collection;
use Spatie\Permission\Models\Role as RoleModel;

/**
 * Built-in roles (Role enum) combined with per-company custom roles (roles table, is_custom).
 */
final class RoleCatalog
{
    public const PREFIX = 'custom_';

    /** @var array<string, ?string> custom role labels keyed by "company:name" */
    private static array $cache = [];

    public static function flush(): void
    {
        self::$cache = [];
    }

    public static function label(string $value): string
    {
        return Role::tryFrom($value)?->label() ?? (self::customLabel($value) ?? $value);
    }

    public static function isBuiltin(string $value): bool
    {
        return Role::tryFrom($value) !== null;
    }

    public static function exists(string $value): bool
    {
        return self::isBuiltin($value) || self::customLabel($value) !== null;
    }

    /**
     * Every role selectable in the current company: built-in first, then custom.
     *
     * @return list<array{value: string, label: string, builtin: bool}>
     */
    public static function options(): array
    {
        $options = array_map(fn (Role $r) => ['value' => $r->value, 'label' => $r->label(), 'builtin' => true], Role::cases());

        foreach (self::customRoles() as $role) {
            $options[] = ['value' => $role->name, 'label' => $role->label ?: $role->name, 'builtin' => false];
        }

        return $options;
    }

    /**
     * @return Collection<int, RoleModel>
     */
    public static function customRoles(): Collection
    {
        $companyId = app(CompanyContext::class)->id();

        return $companyId === null
            ? collect()
            : RoleModel::query()->where('company_id', $companyId)->where('is_custom', true)->orderBy('label')->get();
    }

    private static function customLabel(string $value): ?string
    {
        $companyId = app(CompanyContext::class)->id();

        if ($companyId === null || ! str_starts_with($value, self::PREFIX)) {
            return null;
        }

        $key = $companyId.':'.$value;

        if (! array_key_exists($key, self::$cache)) {
            $role = RoleModel::query()->where('company_id', $companyId)->where('name', $value)->where('is_custom', true)->first();
            self::$cache[$key] = $role ? ($role->label ?: $value) : null;
        }

        return self::$cache[$key];
    }
}
