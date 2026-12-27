<?php

namespace App\Modules\Sales\Models;

use App\Models\User;
use App\Modules\Customers\Models\Customer;
use App\Support\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A customer wants money back for delivered goods. Asked for in the web store, or entered by staff. Paying it issues
 * credit notes and records the money that goes out.
 */
class RefundRequest extends Model
{
    use BelongsToCompany;

    /** status => [label, tone] */
    public const STATUSES = [
        'requested' => ['To decide', 'warning'], 'approved' => ['Approved, waiting for goods', 'info'], 'refunded' => ['Refunded', 'success'],
        'declined' => ['Declined', 'danger'], 'cancelled' => ['Withdrawn', 'neutral'],
    ];

    /** Requests that hold their goods: they can't be asked for twice. */
    public const OPEN = ['requested', 'approved'];

    public const CHANGED_MIND = 'changed_mind';

    /** Explained in the customer's own words. */
    public const OTHER = 'other';

    public const REASONS = [
        'damaged' => 'Damaged or faulty', 'wrong' => 'Wrong item sent', 'not_as_described' => 'Not as described', 'missing' => 'Missing from the delivery', self::CHANGED_MIND => 'Changed my mind',
        self::OTHER => 'Other',
    ];

    /** Reasons a photo helps to judge. */
    public const WITH_PHOTO = ['damaged', 'wrong', 'not_as_described'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['photos' => 'array', 'decided_at' => 'datetime', 'credited' => 'decimal:2', 'paid_back' => 'decimal:2'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(RefundRequestLine::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id');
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

    public function creditNotes(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    public function reasonLabel(): string
    {
        return self::REASONS[$this->reason] ?? $this->reason;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status][0] ?? $this->status;
    }

    public function statusTone(): string
    {
        return self::STATUSES[$this->status][1] ?? 'neutral';
    }

    /** "Bank transfer", "Credit on their account". */
    public function methodLabel(): ?string
    {
        return $this->method === 'credit' ? 'Credit on their account' : (Payment::METHODS[$this->method] ?? null);
    }
}
