<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Catalog\Models\ProductVariant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Settings of one SKU at one location: default bin, and the least and most to keep (in base units).
 */
#[Fillable(['company_id', 'variant_id', 'location_id', 'bin_id', 'min_quantity', 'max_quantity'])]
class VariantLocation extends Model
{
    protected function casts(): array
    {
        return ['min_quantity' => 'decimal:3', 'max_quantity' => 'decimal:3'];
    }

    /** Where stock stands against its limits: out, low, over or null when all is well. Items without limits are never flagged. */
    public static function state(float $onHand, float|string|null $min, float|string|null $max): ?string
    {
        return match (true) {
            (float) $min > 0 && $onHand <= 0 => 'out',
            (float) $min > 0 && $onHand < (float) $min => 'low',
            $max !== null && $onHand > (float) $max => 'over',
            default => null,
        };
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
