<?php

namespace App\Support\Enums;

enum TaskType: string
{
    case Call = 'call';
    case WhatsApp = 'whatsapp';
    case Email = 'email';
    case Visit = 'visit';
    case Document = 'document';

    public function label(): string
    {
        return match ($this) {
            self::Call => 'Telepon',
            self::WhatsApp => 'WhatsApp',
            self::Email => 'Email',
            self::Visit => 'Kunjungan',
            self::Document => 'Dokumen',
        };
    }
}
