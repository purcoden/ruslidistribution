<?php

namespace App\Modules\Catalog\Models;

use App\Support\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One SKU. Prices are in the company's GST mode (Settings → GST), costs exclude GST.
 */
#[Fillable([
    'sku', 'options', 'price', 'initial_cost', 'content_quantity', 'content_unit',
    'weight_kg', 'length_cm', 'width_cm', 'height_cm', 'sort',
])]
class ProductVariant extends Model
{
    use BelongsToCompany;

    /** Net content units for shelf labels and unit pricing ($ per kg, per L, …). */
    public const CONTENT_UNITS = ['g' => 'g', 'kg' => 'kg', 'ml' => 'mL', 'l' => 'L', 'ea' => 'each'];

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'price' => 'decimal:2',
            'initial_cost' => 'decimal:4',
            'average_cost' => 'decimal:4',
            'content_quantity' => 'decimal:3',
            'weight_kg' => 'decimal:3',
            'length_cm' => 'decimal:1',
            'width_cm' => 'decimal:1',
            'height_cm' => 'decimal:1',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function barcodes(): HasMany
    {
        return $this->hasMany(ProductBarcode::class, 'variant_id');
    }

    /** The photo of this colour, flavour or size: one of the product's own. */
    public function photo(): BelongsTo
    {
        return $this->belongsTo(ProductPhoto::class, 'photo_id');
    }

    /**
     * "Colour: Grey · Size: L", or null for a product without variants.
     */
    public function optionLabel(): ?string
    {
        $options = $this->options ?? [];

        return $options === [] ? null : collect($options)->map(fn ($value, $name) => "{$name}: {$value}")->implode(' · ');
    }

    /**
     * "500 g", "1.5 L".
     */
    public function contentLabel(): ?string
    {
        if ($this->content_quantity === null || $this->content_unit === null) {
            return null;
        }

        return rtrim(rtrim((string) $this->content_quantity, '0'), '.').' '.(self::CONTENT_UNITS[$this->content_unit] ?? $this->content_unit);
    }
}
