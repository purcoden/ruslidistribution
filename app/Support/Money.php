<?php

namespace App\Support;

final class Money
{
    /**
     * "$1,299.00". Other currencies get their code: "USD 1,299.00".
     */
    public static function format(string|int|float|null $amount, string $currency = 'AUD', int $decimals = 2): string
    {
        if ($amount === null || $amount === '') {
            return '—';
        }

        $number = number_format(abs((float) $amount), $decimals);
        $sign = (float) $amount < 0 ? '−' : '';

        return $currency === 'AUD' ? "{$sign}\${$number}" : "{$sign}{$currency} {$number}";
    }

    /**
     * Cost with up to 4 decimals, trailing zeros beyond cents dropped: 1.2500 → "$1.25", 0.1234 → "$0.1234".
     */
    public static function cost(string|int|float|null $amount): string
    {
        if ($amount === null || $amount === '') {
            return '—';
        }

        $decimals = strlen(rtrim(substr(number_format((float) $amount, 4, '.', ''), -2), '0')) > 0 ? 4 : 2;

        return self::format($amount, 'AUD', $decimals);
    }
}
