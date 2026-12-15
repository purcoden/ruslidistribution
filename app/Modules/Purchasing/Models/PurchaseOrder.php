<?php

namespace App\Modules\Purchasing\Models;

use App\Models\User;
use App\Modules\Inventory\Models\Location;
use App\Support\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Amounts are in the order's currency and exclude GST per line; the AUD value uses the estimated rate
 * (foreign currency per 1 AUD).
 */
class PurchaseOrder extends Model
{
    use BelongsToCompany;

    public const STATUSES = [
        'draft' => ['Draft', 'neutral'],
        'awaiting_approval' => ['Awaiting approval', 'warning'],
        'approved' => ['Approved', 'info'],
        'sent' => ['Sent', 'info'],
        'partially_received' => ['Partially received', 'warning'],
        'received' => ['Received', 'success'],
        'closed' => ['Closed', 'neutral'],
        'cancelled' => ['Cancelled', 'neutral'],
    ];

    /** Statuses in which goods can be received. */
    public const RECEIVABLE = ['approved', 'sent', 'partially_received'];

    /** Statuses still waiting for goods (open orders). */
    public const OPEN = ['draft', 'awaiting_approval', 'approved', 'sent', 'partially_received'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'order_date' => 'date',
            'expected_date' => 'date',
            'approved_at' => 'datetime',
            'sent_at' => 'datetime',
            'closed_at' => 'datetime',
            'exchange_rate' => 'decimal:6',
            'subtotal' => 'decimal:2',
            'tax_total' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class)->orderBy('sort')->orderBy('id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(GoodsReceipt::class)->orderBy('id');
    }

    public function landedCosts(): HasMany
    {
        return $this->hasMany(LandedCost::class)->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status][0] ?? ucfirst($this->status);
    }

    public function statusTone(): string
    {
        return self::STATUSES[$this->status][1] ?? 'neutral';
    }

    public function isForeign(): bool
    {
        return $this->currency !== 'AUD';
    }

    /**
     * Converts an amount in the order's currency to AUD at the given (or the order's estimated) rate.
     */
    public function toAud(float $amount, ?float $rate = null): float
    {
        $rate = $rate ?? (float) $this->exchange_rate;

        return $this->isForeign() && $rate > 0 ? $amount / $rate : $amount;
    }

    public function isEditable(): bool
    {
        return in_array($this->status, ['draft', 'awaiting_approval', 'approved', 'sent'], true);
    }

    public function hasReceipts(): bool
    {
        return in_array($this->status, ['partially_received', 'received', 'closed'], true)
            || $this->lines->contains(fn (PurchaseOrderLine $l) => (float) $l->quantity_received > 0);
    }
}
