<?php

namespace App\Support;

final class Rupiah
{
    /** Rupiah penuh: "Rp 6.080.000". */
    public static function format(int|float $value): string
    {
        return 'Rp '.number_format($value, 0, ',', '.');
    }

    /** Ringkas untuk kartu: "Rp 6,08 M", "Rp 2.640 jt". */
    public static function compact(int|float $value): string
    {
        $abs = abs($value);

        return match (true) {
            $abs >= 1_000_000_000 => 'Rp '.number_format($value / 1_000_000_000, 2, ',', '.').' M',
            $abs >= 1_000_000 => 'Rp '.number_format($value / 1_000_000, 0, ',', '.').' jt',
            default => self::format($value),
        };
    }
}
