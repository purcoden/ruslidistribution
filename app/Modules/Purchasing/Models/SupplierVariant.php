<?php

namespace App\Modules\Purchasing\Models;

use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Catalog\Models\ProductVariant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a supplier calls a SKU and the last price paid (per last_unit, in last_currency).
 */
class SupplierVariant extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['last_price' => 'decimal:4', 'last_ordered_at' => 'date'];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(ProductUnit::class, 'last_unit_id');
    }
}
