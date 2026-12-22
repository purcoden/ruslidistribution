<?php

namespace App\Modules\Store\Support;

/**
 * Which web store a request belongs to. "food" is ANA Food's trade shop (prices after sign-in, accounts approved by staff);
 * "furniture" is ANA Furniture's retail shop (public prices, sign up and buy straight away). Both share the store API.
 */
final class Shop
{
    public const FOOD = 'food';

    public const FURNITURE = 'furniture';

    public static function key(): string
    {
        return request()->attributes->get('shop', self::FOOD);
    }

    public static function isRetail(): bool
    {
        return self::key() === self::FURNITURE;
    }

    public static function companyCode(string $shop): string
    {
        return $shop === self::FURNITURE ? config('store.furniture.company') : config('store.company');
    }

    public static function path(string $shop): string
    {
        return trim($shop === self::FURNITURE ? config('store.furniture.path') : config('store.path'), '/');
    }

    /** A named route of the current shop, e.g. route('api.invoices.pdf') → store.api.invoices.pdf or furniture.api.invoices.pdf. */
    public static function route(string $name, mixed $parameters = []): string
    {
        return route((self::isRetail() ? 'furniture.' : 'store.').$name, $parameters);
    }
}
