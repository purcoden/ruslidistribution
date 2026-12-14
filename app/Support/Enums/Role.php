<?php

namespace App\Support\Enums;

use App\Support\RoleCatalog;

/**
 * Built-in roles (config/rbac.php). Other roles are created per company on the Roles & permissions screen.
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
     * Display label for a role name stored in the database.
     */
    public static function labelFor(string $value): string
    {
        return RoleCatalog::label($value);
    }
}
