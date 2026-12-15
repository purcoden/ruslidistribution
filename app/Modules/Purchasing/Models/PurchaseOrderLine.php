<?php

namespace App\Modules\Purchasing\Models;

use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Settings\Models\TaxCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Quantities are in the line's unit (e.g. cartons); unit_factor converts them to base units.
 */
class PurchaseOrderLine extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'quantity_received' => 'decimal:3', 'price' => 'decimal:4', 'discount_percent' => 'decimal:2', 'line_total' => 'decimal:2', 'tax_amount' => 'decimal:2'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }

    public function taxCode(): BelongsTo
    {
        return $this->belongsTo(TaxCode::class);
    }

    public function remaining(): float
    {
        return max(0.0, round((float) $this->quantity - (float) $this->quantity_received, 3));
    }

    /**
     * Net price per line unit after discount, ex GST.
     */
    public function netPrice(): float
    {
        return (float) $this->price * (1 - (float) $this->discount_percent / 100);
    }

    /**
     * @return array{line_total: float, tax_amount: float}
     */
    public static function amounts(float $quantity, float $price, float $discount, float $taxRate): array
    {
        $total = round($quantity * $price * (1 - $discount / 100), 2);

        return ['line_total' => $total, 'tax_amount' => round($total * $taxRate / 100, 2)];
    }
}
