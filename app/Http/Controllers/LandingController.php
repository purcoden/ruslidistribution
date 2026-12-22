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
            // The furniture shop runs in this app too; ANA_FURNITURE_URL points elsewhere if it moves.
            'shopLinks' => [config('store.furniture.company') => config('group.businesses.FURN.url') ?: route('furniture.app')],
        ]);
    }
}
