<?php

namespace App\Modules\Sales\Models;

use App\Modules\Customers\Models\Customer;
use App\Support\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A tax invoice or a credit note (type credit_note, linked to its invoice). Amounts are stored positive;
 * a credit note reduces what the invoice still owes.
 */
class Invoice extends Model
{
    use BelongsToCompany;

    public const TYPES = ['invoice' => 'Tax invoice', 'credit_note' => 'Credit note'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'invoice_date' => 'date', 'due_date' => 'date',
            'subtotal' => 'decimal:2', 'gst' => 'decimal:2', 'total' => 'decimal:2', 'amount_paid' => 'decimal:2', 'amount_credited' => 'decimal:2',
            'referral_shares' => 'array',
            'emailed_at' => 'datetime', 'reminded_at' => 'datetime',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class)->orderBy('sort');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id');
    }

    public function deliveryNote(): BelongsTo
    {
        return $this->belongsTo(DeliveryNote::class);
    }

    public function original(): BelongsTo
    {
        return $this->belongsTo(self::class, 'invoice_id');
    }

    public function creditNotes(): HasMany
    {
        return $this->hasMany(self::class, 'invoice_id')->where('type', 'credit_note');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    public function isCreditNote(): bool
    {
        return $this->type === 'credit_note';
    }

    /** What the customer still owes on an invoice (negative: they are in credit). */
    public function balance(): float
    {
        return $this->isCreditNote() ? 0.0 : round((float) $this->total - (float) $this->amount_paid - (float) $this->amount_credited, 2);
    }

    public function isOverdue(): bool
    {
        return ! $this->isCreditNote() && $this->balance() > 0 && $this->due_date->lt(today());
    }

    public function statusLabel(): string
    {
        if ($this->isCreditNote()) {
            return 'Credit note';
        }

        return match (true) {
            $this->balance() <= 0 => 'Paid',
            $this->isOverdue() => 'Overdue',
            (float) $this->amount_paid > 0 || (float) $this->amount_credited > 0 => 'Part paid',
            default => 'Unpaid',
        };
    }

    public function statusTone(): string
    {
        return match ($this->statusLabel()) {
            'Paid', 'Credit note' => 'success',
            'Overdue' => 'danger',
            'Part paid' => 'warning',
            default => 'info',
        };
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->where('type', 'invoice')->whereRaw('total - amount_paid - amount_credited > 0');
    }
}
