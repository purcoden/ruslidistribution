<?php

namespace App\Support\Enums;

enum EntityType: string
{
    case Company = 'company';
    case Person = 'person';

    public function label(): string
    {
        return match ($this) {
            self::Company => 'Perusahaan',
            self::Person => 'Perorangan',
        };
    }
}
