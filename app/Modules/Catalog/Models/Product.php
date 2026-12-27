<?php

namespace App\Modules\Catalog\Models;

use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Settings\Models\TaxCode;
use App\Support\BelongsToCompany;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;

/**
 * Product → variants (SKUs) → units. A product without variants still has exactly one SKU.
 * Stock is always kept in the base unit (factor 1). Products are archived, never deleted.
 */
#[Fillable(['name', 'description', 'origin', 'ingredients', 'allergens', 'category_id', 'brand_id', 'supplier_id', 'tax_code_id', 'type', 'has_variants', 'track_expiry', 'active', 'featured', 'web_visible', 'refundable'])]
class Product extends Model
{
    use BelongsToCompany;

    public const TYPES = ['stock' => 'Stock item', 'service' => 'Service (no stock)'];

    protected function casts(): array
    {
        return [
            'has_variants' => 'boolean',
            'track_expiry' => 'boolean',
            'active' => 'boolean',
            'featured' => 'boolean',
            'web_visible' => 'boolean',
            'refundable' => 'boolean',
            'sale_percent' => 'decimal:2',
            'sale_starts_on' => 'date',
            'sale_ends_on' => 'date',
        ];
    }

    /**
     * The percentage off on this day, or null when the product isn't on sale.
     */
    public function salePercentOn(?CarbonInterface $day = null): ?float
    {
        if ($this->sale_percent === null || (float) $this->sale_percent <= 0) {
            return null;
        }
        $day = ($day ?? today())->toDateString();
        if (($this->sale_starts_on && $this->sale_starts_on->toDateString() > $day) || ($this->sale_ends_on && $this->sale_ends_on->toDateString() < $day)) {
            return null;
        }

        return (float) $this->sale_percent;
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /** Where it normally comes from. Each order can still go to another supplier. */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function taxCode(): BelongsTo
    {
        return $this->belongsTo(TaxCode::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('sort')->orderBy('id');
    }

    public function units(): HasMany
    {
        return $this->hasMany(ProductUnit::class)->orderBy('sort')->orderBy('id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(ProductPhoto::class)->orderBy('sort')->orderBy('id');
    }

    public function mainPhoto(): HasOne
    {
        return $this->hasOne(ProductPhoto::class)->oldestOfMany('sort');
    }

    public function isService(): bool
    {
        return $this->type === 'service';
    }

    public function photoUrl(): ?string
    {
        $path = $this->relationLoaded('mainPhoto') ? $this->mainPhoto?->path : $this->photos->first()?->path;

        return $path ? Storage::disk('public')->url($path) : null;
    }
}
