<?php

namespace App\Http\Controllers;

use App\Modules\Organization\Models\Company;
use Illuminate\View\View;

class LandingController extends Controller
{
    public function __invoke(): View
    {
        return view('site.home', [
            'companies' => Company::query()->where('active', true)->orderBy('id')->get(['code', 'name', 'logo_path']),
            'storeCompany' => config('store.company'),
            // The retail shops run in this app too; ANA_FURNITURE_URL / ANA_SHOP_URL point elsewhere if one moves.
            'shopLinks' => [
                config('store.furniture.company') => config('group.businesses.FURN.url') ?: route('furniture.app'),
                config('store.grocery.company') => config('group.businesses.SHOP.url') ?: route('grocery.app'),
            ],
        ]);
    }
}
