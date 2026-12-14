<?php

namespace App\Support\Enums;

use App\Support\RoleCatalog;

/**
 * Role bawaan (config/rbac.php). Role lain dibuat per perusahaan lewat layar Role & Permission.
 */
enum Role: string
{
    case Administrator = 'administrator';

    public function label(): string
    {
        return match ($this) {
            self::Administrator => 'Administrator',
        };
    }

    /**
     * Label untuk nama role di database, dipakai di tampilan.
     */
    public static function labelFor(string $value): string
    {
        return RoleCatalog::label($value);
    }
}
