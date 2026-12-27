<?php

namespace App\Modules\Sales\Models;

use App\Models\User;
use App\Modules\Customers\Models\Customer;
use App\Support\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Money received from a customer. Allocations tie it to invoices; what is left over is the customer's credit.
 */
class Payment extends Model
{
    use BelongsToCompany;

    /** What staff record themselves. */
    public const MANUAL = ['bank_transfer' => 'Bank transfer', 'cash' => 'Cash', 'cheque' => 'Cheque', 'card' => 'Card', 'payid' => 'PayID', 'wise' => 'Wise'];

    /** Taken through a provider's API, which is also how they are refunded. */
    public const THROUGH_API = ['square' => 'Card (Square)', 'paypal' => 'PayPal'];

    public const METHODS = self::MANUAL + self::THROUGH_API;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['paid_on' => 'date', 'amount' => 'decimal:2'];
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function unallocated(): float
    {
        return round((float) $this->amount - (float) $this->allocations->sum('amount'), 2);
    }
}
