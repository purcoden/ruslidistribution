<?php

namespace App\Modules\Sales\Models;

use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Customers\Models\Customer;
use App\Support\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A special price for one customer in one company, optionally until a date.
 */
#[Fillable(['company_id', 'variant_id', 'unit_id', 'type', 'value', 'valid_until'])]
class CustomerPrice extends Model
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return ['value' => 'decimal:2', 'valid_until' => 'date'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(ProductUnit::class);
    }

    public function isExpired(): bool
    {
        return $this->valid_until !== null && $this->valid_until->lt(today());
    }
}
