<?php

namespace App\Modules\Store\Support;

use App\Modules\Store\Models\StorePageImage;

/**
 * The pictures behind each page title in the online shops. Staff choose them per page; until they do, a page shows
 * the shop's standard pictures from public/images/page-headers.
 */
final class PageHeaders
{
    public const MAX_IMAGES = 6;

    /** page key => [name in the admin panel, standard pictures] */
    private const PAGES = [
        Shop::FOOD => [
            'categories' => ['Shop & categories', ['peppercorns', 'nasi-goreng-kerupuk', 'spice-spoons']],
            'articles' => ['Articles', ['spice-spoons', 'nasi-goreng-kerupuk', 'pepper-bowl']],
            'about' => ['About', ['nasi-goreng-kerupuk', 'pepper-bowl', 'nasi-goreng']],
            'contact' => ['Contact', ['spice-spoons', 'nasi-goreng', 'peppercorns']],
            'wishlist' => ['Wishlist', ['nasi-goreng', 'peppercorns']],
            'cart' => ['Cart', ['pepper-bowl', 'nasi-goreng-kerupuk']],
            'checkout' => ['Checkout', ['spice-spoons']],
            'orders' => ['My orders', ['peppercorns', 'pepper-bowl']],
            'account' => ['My account', ['pepper-bowl', 'spice-spoons']],
        ],
        Shop::FURNITURE => [
            'shop' => ['Shop & categories', ['living', 'dining-round', 'bedroom-pine']],
            'promo' => ['Promo & sale', ['room', 'dining-oak', 'sofa-grey']],
            'articles' => ['Articles', ['project', 'dining-oak', 'room']],
            'about' => ['About', ['dining-oak', 'living', 'project']],
            'contact' => ['Contact', ['dining-round', 'project', 'room']],
            'wishlist' => ['Wishlist', ['sofa-grey', 'living']],
            'cart' => ['Cart', ['room', 'dining-round']],
            'checkout' => ['Checkout', ['project']],
            'account' => ['My account', ['living', 'sofa-grey']],
        ],
        Shop::GROCERY => [
            'shop' => ['Shop & categories', ['aisle', 'pantry-jars', 'home']],
            'promo' => ['Promo & sale', ['pantry-jars', 'pantry', 'aisle']],
            'articles' => ['Articles', ['pantry', 'pantry-shelf', 'home']],
            'about' => ['About', ['home', 'aisle', 'pantry-jars']],
            'contact' => ['Contact', ['pantry-shelf', 'aisle']],
            'wishlist' => ['Wishlist', ['pantry-shelf', 'pantry']],
            'cart' => ['Cart', ['aisle', 'pantry-jars']],
            'checkout' => ['Checkout', ['pantry-jars']],
            'account' => ['My account', ['pantry', 'home']],
        ],
    ];

    /** @return array<string, string> page key => name */
    public static function pages(?string $shop): array
    {
        return array_map(fn (array $page) => $page[0], self::PAGES[$shop] ?? []);
    }

    /** @return list<string> */
    public static function standard(string $shop, string $page): array
    {
        return array_map(fn (string $file) => "/images/page-headers/{$shop}/{$file}.webp", self::PAGES[$shop][$page][1] ?? []);
    }

    /**
     * What every page of a shop shows right now.
     *
     * @return array<string, list<string>> page key => picture addresses
     */
    public static function for(int $companyId, string $shop): array
    {
        $own = StorePageImage::query()->where('company_id', $companyId)->orderBy('sort')->orderBy('id')->get()->groupBy('page');

        return collect(self::pages($shop))
            ->map(fn ($name, $page) => $own->get($page)?->map->url()->values()->all() ?? self::standard($shop, $page))
            ->all();
    }
}
