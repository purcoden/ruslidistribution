<?php

namespace App\Modules\Purchasing\Support\Concerns;

use App\Modules\Purchasing\Models\PurchaseOrder;
use Illuminate\Validation\ValidationException;

trait LocksOrders
{
    /**
     * @param  list<string>  $statuses
     */
    private function lockOrder(PurchaseOrder $order, array $statuses): PurchaseOrder
    {
        $locked = PurchaseOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

        if (! in_array($locked->status, $statuses, true)) {
            throw ValidationException::withMessages(['order' => "{$locked->number} is {$locked->statusLabel()}. Refresh the page."]);
        }

        return $locked;
    }
}
