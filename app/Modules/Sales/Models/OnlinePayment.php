<?php

namespace App\Modules\Sales\Models;

use App\Modules\Organization\Models\Company;
use App\Support\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * One attempt to pay by card or PayPal: on the web for an order, or at the counter before the sale exists.
 */
class OnlinePayment extends Model
{
    use BelongsToCompany;

    /** web: from an order. scan: a QR code at the counter. terminal: a Square Terminal at the counter. */
    public const KINDS = ['web' => 'Online', 'scan' => 'Scan to pay', 'terminal' => 'Square Terminal'];

    protected $guarded = [];

    protected $attributes = ['status' => 'pending', 'refunded' => 0];

    protected static function booted(): void
    {
        static::creating(fn (self $payment) => $payment->token ??= (string) Str::ulid());
    }

    protected function casts(): array
    {
        return ['sandbox' => 'boolean', 'amount' => 'decimal:2', 'refunded' => 'decimal:2', 'checked_at' => 'datetime', 'paid_at' => 'datetime'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function cents(): int
    {
        return (int) round((float) $this->amount * 100);
    }

    /** What can still be sent back through the provider. */
    public function refundable(): float
    {
        return $this->status === 'paid' ? max(0.0, round((float) $this->amount - (float) $this->refunded, 2)) : 0.0;
    }

    public function label(): string
    {
        return PaymentGateway::PROVIDERS[$this->provider].($this->detail ? " · {$this->detail}" : '');
    }

    /**
     * Money that came in without a sale to go with it: the order was called off, or the counter sale never finished.
     */
    public function scopeStranded(Builder $query): void
    {
        $query->where('status', 'paid')->whereColumn('refunded', '<', 'amount')->where(fn ($q) => $q
            ->where(fn ($q) => $q->whereNull('sales_order_id')->where('paid_at', '<', now()->subMinutes(5)))
            ->orWhereHas('order', fn ($o) => $o->whereIn('status', ['cancelled', 'rejected'])));
    }
}
