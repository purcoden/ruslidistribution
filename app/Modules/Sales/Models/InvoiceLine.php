<?php

namespace App\Modules\Sales\Models;

use App\Modules\Catalog\Models\ProductVariant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceLine extends Model
{
    protected $guarded = [];

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3', 'quantity_base' => 'decimal:3', 'unit_price' => 'decimal:2', 'points_discount' => 'decimal:2', 'deal_discount' => 'decimal:2', 'tax_rate' => 'decimal:2',
            'net' => 'decimal:2', 'gst' => 'decimal:2', 'total' => 'decimal:2', 'unit_cost' => 'decimal:4',
        ];
    }
}
