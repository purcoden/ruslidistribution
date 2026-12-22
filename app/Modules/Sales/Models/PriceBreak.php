<?php

namespace App\Modules\Sales\Models;

use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Catalog\Models\ProductVariant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A lower price per unit from a quantity, e.g. 5+ cartons. Without a unit it is per base unit and counts base units.
 * It replaces the base price; level discounts and customer prices still apply.
 */
#[Fillable(['company_id', 'variant_id', 'unit_id', 'min_quantity', 'price'])]
class PriceBreak extends Model
{
    protected function casts(): array
    {
        return ['min_quantity' => 'decimal:3', 'price' => 'decimal:2'];
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(ProductUnit::class);
    }
}
