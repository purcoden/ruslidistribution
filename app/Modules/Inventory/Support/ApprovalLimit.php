<?php

namespace App\Modules\Inventory\Support;

/**
 * "0 = no approval needed", otherwise documents above the limit wait for someone with approve permission.
 */
final class ApprovalLimit
{
    public static function needsApproval(float|string|null $limit, float $value): bool
    {
        return (float) $limit > 0 && round($value, 2) > (float) $limit;
    }
}
