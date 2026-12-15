<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Catalog\Models\ProductVariant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Settings of one SKU at one location: default bin and minimum stock (in base units).
 */
#[Fillable(['company_id', 'variant_id', 'location_id', 'bin_id', 'min_quantity'])]
class VariantLocation extends Model
{
    protected function casts(): array
    {
        return ['min_quantity' => 'decimal:3'];
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function bin(): BelongsTo
    {
        return $this->belongsTo(Bin::class);
    }
}
