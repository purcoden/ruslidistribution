<?php

namespace App\Modules\Store\Models;

use App\Modules\Catalog\Models\Product;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['name', 'location', 'quote', 'rating', 'product_id', 'published', 'sort'])]
class StoreTestimonial extends Model
{
    protected function casts(): array
    {
        return ['published' => 'boolean', 'verified_purchase' => 'boolean', 'rating' => 'integer'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
