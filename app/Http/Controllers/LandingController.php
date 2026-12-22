<?php

namespace App\Http\Controllers;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Organization\Models\Company;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class LandingController extends Controller
{
    public function __invoke(): View
    {
        $companies = Company::query()->where('active', true)->orderBy('id')->get(['id', 'code', 'name', 'logo_path']);
        $store = $companies->firstWhere('code', config('store.company'));

        return view('site.home', [
            'companies' => $companies,
            'storeCompany' => config('store.company'),
            ...$this->shop($store),
        ]);
    }

    /**
     * What the web store sells, for the landing page: real counts and a few featured products.
     *
     * @return array{productCount: int, ranges: list<string>, featured: Collection<int, ProductVariant>}
     */
    private function shop(?Company $store): array
    {
        if (! $store) {
            return ['productCount' => 0, 'ranges' => [], 'featured' => collect()];
        }

        $products = Product::query()->where('company_id', $store->id)
            ->where('active', true)->where('web_visible', true)->where('type', 'stock');

        $featured = ProductVariant::query()->where('company_id', $store->id)
            ->whereHas('product', fn ($q) => $q->where('active', true)->where('web_visible', true)->where('type', 'stock'))
            ->with(['product.category', 'product.mainPhoto'])
            ->get()
            ->sortBy(fn (ProductVariant $v) => [$v->product->featured ? 0 : 1, $v->product->mainPhoto ? 0 : 1, $v->product->name])
            ->unique('product_id')->take(4)->values();

        return [
            'productCount' => (clone $products)->count(),
            'ranges' => (clone $products)->with('category')->get()->pluck('category.name')->filter()->unique()->sort()->values()->all(),
            'featured' => $featured,
        ];
    }
}
