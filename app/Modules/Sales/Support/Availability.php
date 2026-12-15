<?php

namespace App\Modules\Sales\Support;

use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesOrderLine;

/**
 * Stock on hand minus what open orders have promised to customers (all in base units).
 * Reservations are the undelivered part of open orders, so there is nothing to keep in step.
 */
final class Availability
{
    /**
     * @param  list<int>  $variantIds
     * @return array<int, array{on_hand: float, reserved: float, available: float}>
     */
    public static function for(int $companyId, array $variantIds, ?int $exceptOrderId = null): array
    {
        $onHand = StockLevel::query()->where('company_id', $companyId)->whereIn('variant_id', $variantIds)
            ->selectRaw('variant_id, sum(quantity) as qty')->groupBy('variant_id')->pluck('qty', 'variant_id');

        $reserved = SalesOrderLine::query()->whereIn('variant_id', $variantIds)
            ->whereHas('order', fn ($q) => $q->where('company_id', $companyId)->whereIn('status', SalesOrder::OPEN)->when($exceptOrderId, fn ($q) => $q->whereKeyNot($exceptOrderId)))
            ->selectRaw('variant_id, sum(quantity_base - shipped_base) as qty')->groupBy('variant_id')->pluck('qty', 'variant_id');

        $result = [];
        foreach ($variantIds as $id) {
            $have = (float) ($onHand[$id] ?? 0);
            $held = (float) ($reserved[$id] ?? 0);
            $result[$id] = ['on_hand' => $have, 'reserved' => $held, 'available' => round($have - $held, 3)];
        }

        return $result;
    }
}
