<?php

namespace App\Modules\Sales\Models;

use App\Models\User;
use App\Modules\Customers\Models\Customer;
use App\Support\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A customer order. Staff and web orders reserve stock until delivered; POS sales are completed on the spot.
 */
class SalesOrder extends Model
{
    use BelongsToCompany;

    public const STATUSES = [
        'pending' => 'Waiting for approval',
        'confirmed' => 'Confirmed',
        'completed' => 'Completed',
        'rejected' => 'Rejected',
        'cancelled' => 'Cancelled',
    ];

    public const CHANNELS = ['staff' => 'Staff', 'web' => 'Web store', 'pos' => 'POS'];

    /** Orders that still hold stock for the customer. */
    public const OPEN = ['pending', 'confirmed'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'order_date' => 'date', 'delivery_date' => 'date', 'decided_at' => 'datetime', 'cancelled_at' => 'datetime', 'making_at' => 'datetime', 'ready_at' => 'datetime',
            'pay_first' => 'boolean', 'subtotal' => 'decimal:2', 'gst' => 'decimal:2', 'total' => 'decimal:2',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SalesOrderLine::class)->orderBy('sort');
    }

    /** Where the goods go when the order was taken with one or more recipients. */
    public function destinations(): HasMany
    {
        return $this->hasMany(SalesOrderDestination::class)->orderBy('sort');
    }

    public function deliveryNotes(): HasMany
    {
        return $this->hasMany(DeliveryNote::class);
    }

    /** Money received for this order itself, before or besides its invoices. */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class)->where('type', 'invoice');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(RefundRequest::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function statusTone(): string
    {
        return match ($this->status) {
            'pending' => 'warning',
            'confirmed' => 'info',
            'completed' => 'success',
            'rejected', 'cancelled' => 'danger',
            default => 'neutral',
        };
    }

    /**
     * What is still to be paid: the order total less payments for the order and what its invoices already got.
     */
    public function outstanding(): float
    {
        $this->loadMissing(['payments.allocations', 'invoices']);
        $ahead = $this->payments->sum(fn (Payment $p) => $p->unallocated());
        $settled = $this->invoices->sum(fn (Invoice $i) => (float) $i->amount_paid + (float) $i->amount_credited);

        return max(0.0, round((float) $this->total - $ahead - $settled, 2));
    }

    /** Goods may not leave yet: the order is paid before delivery and the money isn't in. */
    public function awaitsPayment(): bool
    {
        return $this->pay_first && $this->isOpen() && $this->outstanding() > 0.004;
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    /**
     * Open orders can be changed until something has been delivered.
     */
    public function isEditable(): bool
    {
        return $this->isOpen() && $this->channel !== 'pos' && (float) $this->lines->sum('shipped_base') === 0.0;
    }
}
