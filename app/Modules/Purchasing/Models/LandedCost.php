<?php

namespace App\Modules\Purchasing\Models;

use App\Models\User;
use App\Support\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Import costs (freight, insurance, duty, broker…) shared over the goods received on an order.
 * Import GST is kept separately and never added to cost.
 */
class LandedCost extends Model
{
    use BelongsToCompany;

    public const TYPES = ['freight' => 'Freight', 'insurance' => 'Insurance', 'duty' => 'Customs duty', 'broker' => 'Customs broker', 'other' => 'Other'];

    public const METHODS = ['value' => 'By value', 'quantity' => 'By quantity', 'weight' => 'By weight', 'volume' => 'By volume'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['total_aud' => 'decimal:2', 'import_gst' => 'decimal:2'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(LandedCostLine::class)->orderBy('id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(LandedCostAllocation::class)->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
