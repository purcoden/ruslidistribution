<?php

namespace App\Modules\Sales\Models;

use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Sales\Support\Refunds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesOrderLine extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3', 'quantity_base' => 'decimal:3', 'shipped_base' => 'decimal:3',
            'unit_price' => 'decimal:2', 'points_discount' => 'decimal:2', 'deal_discount' => 'decimal:2', 'list_price' => 'decimal:2', 'tax_rate' => 'decimal:2',
            'net' => 'decimal:2', 'gst' => 'decimal:2', 'total' => 'decimal:2', 'unit_cost' => 'decimal:4',
        ];
    }

    /** The rule for changing one's mind is the one of the day it was sold. */
    protected static function booted(): void
    {
        static::creating(function (self $line): void {
            $product = $line->variant_id ? ProductVariant::query()->with('product.company')->find($line->variant_id)?->product : null;
            $line->refund_days = $product ? Refunds::days($product->company, (bool) $product->refundable) : null;
        });
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }

    public function destination(): BelongsTo
    {
        return $this->belongsTo(SalesOrderDestination::class);
    }

    /** Base units still to deliver. */
    public function remainingBase(): float
    {
        return max(0.0, round((float) $this->quantity_base - (float) $this->shipped_base, 3));
    }

    /** Value still to deliver, incl. GST. */
    public function remainingValue(): float
    {
        $base = (float) $this->quantity_base;

        return $base > 0 ? round((float) $this->total * $this->remainingBase() / $base, 2) : 0.0;
    }
}
