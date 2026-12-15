<?php

namespace App\Modules\Sales\Support;

use App\Support\Money;

/**
 * A price written as a fixed amount or as a discount off the base price.
 */
final class PriceRule
{
    public const TYPES = ['fixed' => 'Fixed price', 'discount' => '% off base price'];

    public static function apply(string $type, float $value, float $base): float
    {
        return round($type === 'fixed' ? $value : $base * (1 - $value / 100), 2);
    }

    public static function describe(string $type, float|string $value): string
    {
        return $type === 'fixed' ? Money::format($value) : self::percent($value).' off';
    }

    public static function percent(float|string $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.').'%';
    }
}
