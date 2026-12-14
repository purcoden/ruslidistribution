<?php

namespace App\Support;

/**
 * Australian Business Number: 11 digits with a mod-89 check (ABR's published algorithm).
 */
final class Abn
{
    private const WEIGHTS = [10, 1, 3, 5, 7, 9, 11, 13, 15, 17, 19];

    /**
     * Digits only, so "51 824 753 556" and "51-824-753-556" are stored the same way.
     */
    public static function normalise(?string $value): string
    {
        return preg_replace('/\D/', '', (string) $value) ?? '';
    }

    public static function isValid(?string $value): bool
    {
        $digits = self::normalise($value);

        if (strlen($digits) !== 11 || $digits[0] === '0') {
            return false;
        }

        $sum = 0;

        foreach (str_split($digits) as $i => $digit) {
            $sum += ((int) $digit - ($i === 0 ? 1 : 0)) * self::WEIGHTS[$i];
        }

        return $sum % 89 === 0;
    }

    /**
     * "51824753556" → "51 824 753 556". Anything that isn't 11 digits is returned unchanged.
     */
    public static function format(?string $value): string
    {
        $digits = self::normalise($value);

        if (strlen($digits) !== 11) {
            return (string) $value;
        }

        return implode(' ', [substr($digits, 0, 2), substr($digits, 2, 3), substr($digits, 5, 3), substr($digits, 8, 3)]);
    }
}
