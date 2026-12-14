<?php

namespace App\Support\Enums;

enum TargetMetric: string
{
    case Revenue = 'revenue';
    case NewCustomers = 'new_customers';
    case Visits = 'visits';
    case Quotations = 'quotations';

    public function label(): string
    {
        return match ($this) {
            self::Revenue => 'Omzet (deal won)',
            self::NewCustomers => 'Customer baru',
            self::Visits => 'Kunjungan selesai',
            self::Quotations => 'Quotation terkirim',
        };
    }

    public function isMoney(): bool
    {
        return $this === self::Revenue;
    }

    public function format(int|float $value): string
    {
        return $this->isMoney() ? 'Rp '.number_format($value, 0, ',', '.') : number_format($value, 0, ',', '.');
    }
}
