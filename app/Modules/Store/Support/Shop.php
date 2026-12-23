<?php

namespace App\Modules\Store\Support;

/**
 * Which web store a request belongs to. "food" is ANA Food's trade shop (prices after sign-in, accounts approved by staff).
 * "furniture" (ANA Furniture) and "grocery" (ANA Shop) are retail shops: public prices, sign up and buy straight away.
 * All share the store API; config/store.php holds each shop's company and address.
 */
final class Shop
{
    public const FOOD = 'food';

    public const FURNITURE = 'furniture';

    public const GROCERY = 'grocery';

    /** Retail shops: key => route name prefix. */
    public const RETAIL = [self::FURNITURE => 'furniture', self::GROCERY => 'grocery'];

    public static function key(): string
    {
        return request()->attributes->get('shop', self::FOOD);
    }

    public static function normalise(string $shop): string
    {
        return array_key_exists($shop, self::RETAIL) ? $shop : self::FOOD;
    }

    public static function isRetail(?string $shop = null): bool
    {
        return array_key_exists($shop ?? self::key(), self::RETAIL);
    }

    public static function companyCode(string $shop): string
    {
        return self::isRetail($shop) ? config("store.{$shop}.company") : config('store.company');
    }

    public static function path(string $shop): string
    {
        return trim(self::isRetail($shop) ? config("store.{$shop}.path") : config('store.path'), '/');
    }

    /** The shop a company sells through, if it has one. */
    public static function forCompany(?string $code): ?string
    {
        if ($code === null) {
            return null;
        }
        foreach (array_keys(self::RETAIL) as $shop) {
            if (config("store.{$shop}.company") === $code) {
                return $shop;
            }
        }

        return $code === config('store.company') ? self::FOOD : null;
    }

    /** Company codes that run an online shop. */
    public static function companyCodes(): array
    {
        return [config('store.company'), ...array_map(fn ($shop) => config("store.{$shop}.company"), array_keys(self::RETAIL))];
    }

    /** A named route of a shop (the current one by default), e.g. route('api.invoices.pdf') → store.api.invoices.pdf or furniture.api.invoices.pdf. */
    public static function route(string $name, mixed $parameters = [], ?string $shop = null): string
    {
        $shop ??= self::key();

        return route((self::RETAIL[$shop] ?? 'store').'.'.$name, $parameters);
    }
}
