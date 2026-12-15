<?php

namespace App\Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A barcode for one SKU in one unit. Unique within a company; the same code may exist in another company.
 * "internal" codes were generated here for goods without a manufacturer barcode.
 */
#[Fillable(['company_id', 'unit_id', 'code', 'internal'])]
class ProductBarcode extends Model
{
    protected function casts(): array
    {
        return ['internal' => 'boolean'];
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(ProductUnit::class, 'unit_id');
    }
}
