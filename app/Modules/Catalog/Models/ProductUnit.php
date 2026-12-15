<?php

namespace App\Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A unit of a product: the base unit (factor 1, e.g. Pcs) or a pack of it (Carton = 24 Pcs).
 */
#[Fillable(['name', 'factor', 'sort'])]
class ProductUnit extends Model
{
    protected function casts(): array
    {
        return ['factor' => 'integer'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function isBase(): bool
    {
        return $this->factor === 1;
    }
}
