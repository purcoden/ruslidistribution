<?php

namespace App\Support\Enums;

enum VisitStatus: string
{
    case Planned = 'planned';
    case InProgress = 'in_progress';
    case Done = 'done';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Planned => 'Terjadwal',
            self::InProgress => 'Sedang berlangsung',
            self::Done => 'Selesai',
            self::Cancelled => 'Dibatalkan',
        };
    }
}
