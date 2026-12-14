<?php

namespace App\Support\Enums;

enum VisitReview: string
{
    case None = 'none';
    case Pending = 'pending';
    case Validated = 'validated';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::None => 'Bersih',
            self::Pending => 'Perlu review',
            self::Validated => 'Divalidasi',
            self::Rejected => 'Ditolak',
        };
    }
}
