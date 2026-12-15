<?php

namespace App\Modules\Inventory\Models;

use App\Support\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A stock correction with a reason. Above the company's approval limit it waits for approval.
 */
class StockAdjustment extends Model
{
    use BelongsToCompany, StockDocument;

    public const REASONS = [
        'damaged' => 'Damaged',
        'expired' => 'Expired',
        'lost' => 'Lost or stolen',
        'error' => 'Data entry error',
        'found' => 'Found stock',
        'count' => 'Stock count',
        'opening' => 'Opening stock',
        'other' => 'Other',
    ];

    /** Reasons staff choose on the form; count and opening come from stock counts. */
    public const MANUAL_REASONS = ['damaged', 'expired', 'lost', 'error', 'found', 'other'];

    public const STATUSES = [
        'pending' => ['Awaiting approval', 'warning'],
        'posted' => ['Posted', 'success'],
        'rejected' => ['Rejected', 'danger'],
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['total_value' => 'decimal:2', 'decided_at' => 'datetime'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(StockAdjustmentLine::class, 'adjustment_id')->orderBy('id');
    }

    public function reasonLabel(): string
    {
        return self::REASONS[$this->reason] ?? $this->reason;
    }
}
