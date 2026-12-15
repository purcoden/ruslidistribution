<?php

namespace App\Modules\Inventory\Support;

use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Inventory\Models\StockBatch;

/**
 * One change to post: positive quantity adds stock, negative removes it (base units).
 * A cost is only used for stock coming in; stock going out always leaves at average cost.
 */
final readonly class StockEntry
{
    public function __construct(
        public ProductVariant $variant,
        public int $locationId,
        public float $quantity,
        public ?StockBatch $batch = null,
        public ?float $unitCost = null,
        public bool $updatesAverage = false,
        public ?string $note = null,
    ) {}
}
