<?php

namespace App\Modules\Catalog\Support;

use App\Modules\Catalog\Models\ProductVariant;
use App\Support\Money;

/**
 * Unit pricing from a variant's net content: "$4.80 per kg", per 100 g / 100 mL below 1 kg / 1 L, per item for
 * multipacks. Used on shelf labels and in the shops.
 */
final class UnitPrice
{
    public static function label(ProductVariant $variant, float $price, int $factor = 1): ?string
    {
        $quantity = (float) $variant->content_quantity * $factor;
        if ($quantity <= 0 || $variant->content_unit === null) {
            return null;
        }

        [$base, $big, $small] = match ($variant->content_unit) {
            'g' => [$quantity, 'kg', '100 g'],
            'kg' => [$quantity * 1000, 'kg', '100 g'],
            'ml' => [$quantity, 'L', '100 mL'],
            'l' => [$quantity * 1000, 'L', '100 mL'],
            default => [null, null, null],
        };

        if ($base === null) {
            return $quantity > 1 ? Money::format($price / $quantity).' each' : null;
        }

        return $base >= 1000
            ? Money::format($price / ($base / 1000))." per {$big}"
            : Money::format($price / ($base / 100))." per {$small}";
    }
}
