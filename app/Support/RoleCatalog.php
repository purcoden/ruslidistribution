<?php

namespace App\Support;

use App\Modules\Organization\Support\AccessLevel;
use App\Support\Enums\Role;
use Illuminate\Support\Collection;
use Spatie\Permission\Models\Role as RoleModel;

/**
 * Role bawaan (enum Role) digabung dengan role kustom per perusahaan (tabel roles, is_custom).
 * Role kustom menyimpan label dan cakupan data (all/branch/own) sendiri.
 */
final class RoleCatalog
{
    public const PREFIX = 'custom_';

    /** @var array<string, array{label: string, level: AccessLevel, builtin: bool}> */
    private static array $cache = [];

    public static function flush(): void
    {
        self::$cache = [];
    }

    public static function levelOf(string $value): AccessLevel
    {
        return match (true) {
            in_array($value, [Role::AdminGroup->value, Role::Direksi->value], true) => AccessLevel::All,
            in_array($value, [Role::Manager->value, Role::Supervisor->value], true) => AccessLevel::Branch,
            default => self::custom($value)['level'] ?? AccessLevel::Own,
        };
    }

    public static function label(string $value): string
    {
        return Role::tryFrom($value)?->label() ?? (self::custom($value)['label'] ?? $value);
    }

    public static function isBuiltin(string $value): bool
    {
        return Role::tryFrom($value) !== null;
    }

    /**
     * Cabang wajib untuk role ini? Sales dan Supervisor bawaan, serta semua role kustom non-"all".
     */
    public static function requiresBranch(string $value): bool
    {
        if (in_array($value, [Role::Sales->value, Role::Supervisor->value], true)) {
            return true;
        }

        return ! self::isBuiltin($value) && self::levelOf($value) !== AccessLevel::All;
    }

    /**
     * Semua role yang bisa dipilih di perusahaan aktif: bawaan dulu, lalu kustom.
     *
     * @return list<array{value: string, label: string, builtin: bool}>
     */
    public static function options(): array
    {
        // Direksi/owner memutuskan di luar aplikasi: role ini tidak lagi ditawarkan, kecuali sudah dipakai di perusahaan ini.
        $directorInUse = self::directorInUse();
        $options = array_map(
            fn (Role $r) => ['value' => $r->value, 'label' => $r->label(), 'builtin' => true],
            array_values(array_filter(Role::cases(), fn (Role $r) => $r !== Role::Direksi || $directorInUse)),
        );

        foreach (self::customRoles() as $role) {
            $options[] = ['value' => $role->name, 'label' => $role->label ?: $role->name, 'builtin' => false];
        }

        return $options;
    }

    private static function directorInUse(): bool
    {
        $companyId = app(CompanyContext::class)->id();

        if ($companyId === null) {
            return false;
        }

        return RoleModel::query()->where('company_id', $companyId)->where('name', Role::Direksi->value)
            ->whereHas('users')->exists();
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

    public static function exists(string $value): bool
    {
        return self::isBuiltin($value) || self::custom($value) !== null;
    }

    /**
     * @return ?array{label: string, level: AccessLevel, builtin: bool}
     */
    private static function custom(string $value): ?array
    {
        $companyId = app(CompanyContext::class)->id();
        $key = $companyId.':'.$value;

        if (array_key_exists($key, self::$cache)) {
            return self::$cache[$key];
        }

        if ($companyId === null || ! str_starts_with($value, self::PREFIX)) {
            return null;
        }

        $role = RoleModel::query()->where('company_id', $companyId)->where('name', $value)->where('is_custom', true)->first();

        return self::$cache[$key] = $role ? [
            'label' => $role->label ?: $value,
            'level' => match ($role->access_level) {
                'all' => AccessLevel::All, 'branch' => AccessLevel::Branch, default => AccessLevel::Own,
            },
            'builtin' => false,
        ] : null;
    }
}
