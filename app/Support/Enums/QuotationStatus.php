<?php

namespace App\Support\Enums;

enum QuotationStatus: string
{
    case Draft = 'draft';
    case PendingApproval = 'pending_approval';
    case Approved = 'approved';
    case Sent = 'sent';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Expired = 'expired';
    case Superseded = 'superseded';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::PendingApproval => 'Menunggu approval',
            self::Approved => 'Disetujui',
            self::Sent => 'Terkirim',
            self::Accepted => 'Diterima customer',
            self::Rejected => 'Ditolak customer',
            self::Expired => 'Kedaluwarsa',
            self::Superseded => 'Digantikan revisi',
        };
    }

    /** Boleh dilihat/diunduh customer (sudah lewat approval). */
    public function isIssued(): bool
    {
        return in_array($this, [self::Approved, self::Sent, self::Accepted, self::Rejected, self::Expired, self::Superseded], true);
    }
}
