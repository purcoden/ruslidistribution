<?php

namespace App\Modules\Sales\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One change of a customer's points at one company. The balance is the sum.
 */
class PointEntry extends Model
{
    public const KINDS = ['signup' => 'Welcome points', 'earned' => 'From an order', 'unearned' => 'Goods returned', 'redeemed' => 'Used on an order', 'returned' => 'Given back', 'adjusted' => 'Changed by our team',
        'referral' => 'A friend’s order', 'unreferral' => 'A friend returned goods'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['points' => 'integer'];
    }

    /** Someone else's order: this customer may know the points, not the order. */
    public function isReferral(): bool
    {
        return $this->level !== null;
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function label(): string
    {
        return (self::KINDS[$this->kind] ?? $this->kind).($this->level > 1 ? ", level {$this->level}" : '');
    }
}
