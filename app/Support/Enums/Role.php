<?php

namespace App\Support\Enums;

use App\Support\RoleCatalog;

enum Role: string
{
    case AdminGroup = 'admin_group';
    case Direksi = 'direksi';
    case Manager = 'manager';
    case Supervisor = 'supervisor';
    case Sales = 'sales';

    public function label(): string
    {
        return match ($this) {
            self::AdminGroup => 'Admin Group',
            self::Direksi => 'Direksi Group',
            self::Manager => 'Manager Cabang',
            self::Supervisor => 'Supervisor',
            self::Sales => 'Sales Executive',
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
