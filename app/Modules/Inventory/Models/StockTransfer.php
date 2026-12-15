<?php

namespace App\Modules\Inventory\Models;

use App\Models\User;
use App\Support\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Draft → Sent (stock leaves the origin) → Received (stock arrives; differences recorded). Drafts can be cancelled.
 */
class StockTransfer extends Model
{
    use BelongsToCompany, StockDocument;

    public const STATUSES = [
        'draft' => ['Draft', 'neutral'],
        'sent' => ['In transit', 'info'],
        'received' => ['Received', 'success'],
        'cancelled' => ['Cancelled', 'neutral'],
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'received_at' => 'datetime'];
    }

    public function from(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'from_location_id');
    }

    public function to(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'to_location_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(StockTransferLine::class, 'transfer_id')->orderBy('id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function hasDifferences(): bool
    {
        return $this->lines->contains(fn (StockTransferLine $l) => $l->quantity_received !== null && round((float) $l->quantity_received - (float) $l->quantity, 3) != 0);
    }
}
