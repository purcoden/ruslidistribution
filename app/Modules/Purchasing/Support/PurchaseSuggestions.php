<?php

namespace App\Modules\Purchasing\Support;

use App\Models\User;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Inventory\Models\Location;
use App\Modules\Organization\Models\Company;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Purchasing\Models\SupplierVariant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Items whose stock plus what's already on order is below the minimum set for a location, topped up to the maximum when there is one,
 * grouped by the supplier they were last ordered from, or else the product's own supplier.
 */
final class PurchaseSuggestions
{
    public function __construct(private readonly PurchaseOrderService $orders) {}

    /**
     * @return Collection<int, object{variant: ProductVariant, location_id: int, on_hand: float, on_order: float, minimum: float, maximum: ?float, need: float, supplier_id: ?int, last_price: ?float, last_currency: ?string, last_unit_id: ?int}>
     */
    public function for(int $companyId, ?int $locationId = null): Collection
    {
        $onOrder = DB::table('purchase_order_lines as l')->join('purchase_orders as o', 'o.id', '=', 'l.purchase_order_id')
            ->where('o.company_id', $companyId)->whereIn('o.status', ['awaiting_approval', 'approved', 'sent', 'partially_received'])
            ->groupBy('l.variant_id', 'o.location_id')
            ->selectRaw('l.variant_id, o.location_id, SUM((l.quantity - l.quantity_received) * l.unit_factor) as qty')
            ->get()->keyBy(fn ($r) => "{$r->variant_id}:{$r->location_id}");

        $rows = DB::table('variant_locations as vl')
            ->leftJoin('stock_levels as s', fn ($j) => $j->on('s.variant_id', '=', 'vl.variant_id')->on('s.location_id', '=', 'vl.location_id'))
            ->where('vl.company_id', $companyId)->whereNotNull('vl.min_quantity')->where('vl.min_quantity', '>', 0)
            ->when($locationId, fn ($q) => $q->where('vl.location_id', $locationId))
            ->get(['vl.variant_id', 'vl.location_id', 'vl.min_quantity', 'vl.max_quantity', DB::raw('COALESCE(s.quantity, 0) as on_hand')]);

        $rows = $rows->map(function ($r) use ($onOrder) {
            $r->on_order = (float) ($onOrder["{$r->variant_id}:{$r->location_id}"]->qty ?? 0);
            $coming = (float) $r->on_hand + $r->on_order;
            $r->need = $coming < (float) $r->min_quantity ? round(max((float) $r->min_quantity, (float) $r->max_quantity) - $coming, 3) : 0;

            return $r;
        })->filter(fn ($r) => $r->need > 0)->values();

        if ($rows->isEmpty()) {
            return collect();
        }

        $variants = ProductVariant::query()->whereIn('id', $rows->pluck('variant_id'))->whereHas('product', fn ($q) => $q->where('active', true)->where('type', 'stock'))
            ->with(['product.units', 'product.taxCode', 'product.supplier'])->get()->keyBy('id');
        $suppliers = SupplierVariant::query()->whereIn('variant_id', $rows->pluck('variant_id'))
            ->whereHas('supplier', fn ($q) => $q->where('active', true))
            ->orderByDesc('last_ordered_at')->orderByDesc('id')->get()->unique('variant_id')->keyBy('variant_id');

        return $rows->filter(fn ($r) => $variants->has($r->variant_id))->map(fn ($r) => (object) [
            'variant' => $variants[$r->variant_id],
            'location_id' => (int) $r->location_id,
            'on_hand' => (float) $r->on_hand,
            'on_order' => $r->on_order,
            'minimum' => (float) $r->min_quantity,
            'maximum' => $r->max_quantity !== null ? (float) $r->max_quantity : null,
            'need' => $r->need,
            'supplier_id' => $suppliers[$r->variant_id]->supplier_id ?? ($variants[$r->variant_id]->product->supplier?->active ? $variants[$r->variant_id]->product->supplier_id : null),
            'last_price' => isset($suppliers[$r->variant_id]) ? (float) $suppliers[$r->variant_id]->last_price : null,
            'last_currency' => $suppliers[$r->variant_id]->last_currency ?? null,
            'last_unit_id' => $suppliers[$r->variant_id]->last_unit_id ?? null,
        ])->values();
    }

    /**
     * Creates a draft order for one supplier and location from the current suggestions. Quantities are
     * rounded up to whole packs of the unit last ordered.
     *
     * @param  list<int>  $variantIds
     */
    public function createOrder(Company $company, Supplier $supplier, Location $location, array $variantIds, User $user): PurchaseOrder
    {
        $items = $this->for($company->id, $location->id)->filter(fn ($s) => in_array($s->variant->id, $variantIds, true));

        if ($items->isEmpty()) {
            throw ValidationException::withMessages(['items' => 'Those items no longer need ordering. Refresh the page.']);
        }

        $taxDefault = $company->taxCodes()->where('active', true)->orderBy('id')->first();
        $lines = $items->map(function ($s) use ($supplier, $taxDefault) {
            $units = $s->variant->product->units;
            $unit = $units->firstWhere('id', $s->last_unit_id) ?? $units->first();
            $factor = max(1, (int) $unit->factor);
            $price = $s->last_price !== null && $s->last_currency === $supplier->currency
                ? $s->last_price
                : ($supplier->currency === 'AUD' ? (float) ($s->variant->initial_cost ?? $s->variant->average_cost ?? 0) * $factor : 0.0);

            return [
                'variant' => $s->variant, 'unit' => $unit, 'quantity' => (float) ceil($s->need / $factor), 'price' => round($price, 4), 'discount' => 0.0,
                'tax' => $s->variant->product->taxCode ?? $taxDefault,
            ];
        })->values()->all();

        return $this->orders->save($company, null, [
            'supplier' => $supplier, 'location' => $location, 'currency' => $supplier->currency,
            // Start from the last rate used for this currency; it's a draft, so it can be corrected before submitting.
            'exchange_rate' => $supplier->currency === 'AUD' ? 1 : (float) (PurchaseOrder::query()->where('company_id', $company->id)
                ->where('currency', $supplier->currency)->latest('id')->value('exchange_rate') ?? 1),
            'order_date' => now()->toDateString(), 'expected_date' => null, 'note' => null,
        ], $lines, $user);
    }
}
