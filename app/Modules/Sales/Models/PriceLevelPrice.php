<?php

namespace App\Modules\Sales\Models;

use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Catalog\Models\ProductVariant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Price of one item in a level. Without a unit it is per base unit and scales with the unit's size.
 */
#[Fillable(['variant_id', 'unit_id', 'type', 'value'])]
class PriceLevelPrice extends Model
{
    protected function casts(): array
    {
        return ['value' => 'decimal:2'];
    }

    public function level(): BelongsTo
    {
        return $this->belongsTo(PriceLevel::class, 'price_level_id');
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
