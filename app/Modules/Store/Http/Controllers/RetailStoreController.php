<?php

namespace App\Modules\Store\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Store\Support\Shop;
use App\Support\CompanyContext;
use Illuminate\Http\Response;

/**
 * Serves a retail shop (resources/retail): ANA Furniture or ANA Shop. Everything it shows comes from the store API.
 */
class RetailStoreController extends Controller
{
    /** Per shop: default logo, favicon (public/images/favicon), page title after the company name, description and browser colour. */
    private const PAGES = [
        Shop::FURNITURE => ['logo' => 'images/brand/ana-furniture.png', 'icon' => 'ana-furniture', 'tagline' => 'Furniture for every room', 'description' => 'Shop sofas, chairs, tables, beds and storage from :name. Delivery or pick-up from our store.', 'theme' => '#FBF6F0'],
        Shop::GROCERY => ['logo' => 'images/brand/ana-shop.png', 'icon' => 'ana-shop', 'tagline' => 'Everyday essentials for every home', 'description' => 'Shop rice, noodles, sauces, snacks, drinks, toiletries and household supplies from :name. Delivery or pick-up from our store.', 'theme' => '#FFFFFF'],
    ];

    public function __construct(private readonly CompanyContext $context) {}

    public function __invoke(): Response
    {
        $shop = Shop::key();
        $company = $this->context->current();

        return response()->view('retail.app', [
            'company' => $company,
            'shop' => $shop,
            'page' => self::PAGES[$shop],
            'api' => url(Shop::path($shop).'/api'),
        ])->header('Cache-Control', 'no-store, private');
    }
}
