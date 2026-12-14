<?php

namespace App\Support\Enums;

enum RecipientStatus: string
{
    case Pending = 'pending';
    case Queued = 'queued';
    case Sent = 'sent';
    case Delivered = 'delivered';
    case Read = 'read';
    case Replied = 'replied';
    case Failed = 'failed';
    case Skipped = 'skipped';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Antre',
            self::Queued => 'Diproses',
            self::Sent => 'Terkirim',
            self::Delivered => 'Sampai',
            self::Read => 'Dibaca',
            self::Replied => 'Dibalas',
            self::Failed => 'Gagal',
            self::Skipped => 'Dilewati',
        };
    }

    /** Urutan kemajuan pengiriman; status hanya boleh maju. */
    public function rank(): int
    {
        return match ($this) {
            self::Pending => 0, self::Queued => 1, self::Sent => 2, self::Delivered => 3, self::Read => 4, self::Replied => 5,
            self::Failed, self::Skipped => -1,
        };
    }
}
