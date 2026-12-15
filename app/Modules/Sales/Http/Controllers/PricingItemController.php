<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Models\ProductBarcode;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Sales\Support\PriceLines;
use App\Support\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PricingItemController extends Controller
{
    public function __invoke(Request $request, CompanyContext $context): JsonResponse
    {
        abort_unless($request->user()->can('pricing.update'), 403);
        $term = trim($request->validate(['q' => ['required', 'string', 'max:100']])['q']);
        $companyId = $context->id();
        $like = addcslashes($term, '%_\\');

        $barcode = ProductBarcode::query()->where('company_id', $companyId)->where('code', $term)->first();
        $variants = ProductVariant::query()->where('company_id', $companyId)
            ->whereHas('product', fn ($q) => $q->where('active', true))
            ->when($barcode, fn ($q) => $q->whereKey($barcode->variant_id), fn ($q) => $q->where(fn ($q) => $q
                ->where('sku', 'like', $like.'%')
                ->orWhereHas('product', fn ($p) => $p->where('name', 'like', '%'.$like.'%'))))
            ->with('product.units')->orderBy('sku')->limit(12)->get();

        return response()->json([
            'exact' => $barcode !== null || ($variants->count() === 1 && strcasecmp($variants[0]->sku, $term) === 0),
            'items' => $variants->map(fn ($v) => PriceLines::item($v))->values(),
        ]);
    }
}
