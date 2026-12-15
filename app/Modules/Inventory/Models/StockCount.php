<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Catalog\Models\ProductCategory;
use App\Support\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Stock take for one location (optionally one category). Counting is blind; the system quantity is
 * captured when each line is counted, so the location keeps trading during the count.
 */
class StockCount extends Model
{
    use BelongsToCompany, StockDocument;

    public const STATUSES = [
        'counting' => ['Counting', 'info'],
        'submitted' => ['Awaiting approval', 'warning'],
        'approved' => ['Approved', 'success'],
        'cancelled' => ['Cancelled', 'neutral'],
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['opening' => 'boolean', 'submitted_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(StockCountLine::class, 'count_id')->orderBy('id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class);
    }

    public function adjustment(): BelongsTo
    {
        return $this->belongsTo(StockAdjustment::class);
    }
}
