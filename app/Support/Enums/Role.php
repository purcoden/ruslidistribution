<?php

namespace App\Support\Enums;

use App\Support\RoleCatalog;

/**
 * Built-in roles (config/rbac.php). Other roles are created per company on the Roles & permissions screen.
 */
enum Role: string
{
    case Administrator = 'administrator';
    case Purchasing = 'purchasing';
    case Warehouse = 'warehouse';

    public function label(): string
    {
        return match ($this) {
            self::Administrator => 'Administrator',
            self::Purchasing => 'Purchasing',
            self::Warehouse => 'Warehouse',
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
