<?php

namespace App\Modules\Labels\Models;

use App\Models\User;
use App\Modules\Catalog\Models\ProductVariant;
use App\Support\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A selling price changed, so the shelf labels or price tags of that SKU must be printed again. One open entry
 * per SKU: a second change updates it.
 */
class LabelReprint extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['old_price' => 'decimal:2', 'new_price' => 'decimal:2', 'printed_at' => 'datetime'];
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }

    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }

    public static function record(ProductVariant $variant, string $oldPrice, string $newPrice): void
    {
        $open = self::query()->where('variant_id', $variant->getKey())->whereNull('printed_at')->first();

        if ($open) {
            (float) $open->old_price === (float) $newPrice
                ? $open->delete()
                : $open->update(['new_price' => $newPrice, 'changed_by' => auth()->id()]);

            return;
        }

        self::query()->create([
            'company_id' => $variant->company_id, 'variant_id' => $variant->getKey(),
            'old_price' => $oldPrice, 'new_price' => $newPrice, 'changed_by' => auth()->id(),
        ]);
    }
}
