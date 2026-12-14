<?php

namespace App\Support\Enums;

enum CustomerStatus: string
{
    case Prospect = 'prospect';
    case Active = 'active';
    case Inactive = 'inactive';

    public function label(): string
    {
        return match ($this) {
            self::Prospect => 'Prospek',
            self::Active => 'Customer aktif',
            self::Inactive => 'Tidak aktif',
        };
    }
}
