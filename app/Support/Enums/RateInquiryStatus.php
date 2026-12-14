<?php

namespace App\Support\Enums;

enum RateInquiryStatus: string
{
    case Open = 'open';
    case Answered = 'answered';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Menunggu harga',
            self::Answered => 'Sudah dijawab',
            self::Closed => 'Ditutup',
        };
    }
}
