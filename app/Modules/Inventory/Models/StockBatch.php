<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Catalog\Models\ProductVariant;
use App\Support\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['company_id', 'variant_id', 'batch_number', 'expiry_date'])]
class StockBatch extends Model
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return ['expiry_date' => 'date'];
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }

    public function levels(): HasMany
    {
        return $this->hasMany(BatchLevel::class, 'batch_id');
    }

    public function label(): string
    {
        if (! $this->expiry_date) {
            return $this->batch_number;
        }
        $expiry = 'Exp '.$this->expiry_date->format('j M Y');

        // Batches named after their expiry date don't need the name repeated.
        return $this->batch_number === 'EXP-'.$this->expiry_date->format('Ymd') ? $expiry : "{$this->batch_number} · {$expiry}";
    }

    /**
     * Finds or creates a batch. Without a batch number, the expiry date names it (e.g. EXP-20270131).
     */
    public static function resolve(ProductVariant $variant, ?string $number, ?string $expiry): self
    {
        $number = trim((string) $number) !== '' ? mb_strtoupper(trim($number)) : 'EXP-'.str_replace('-', '', (string) $expiry);

        return self::query()->firstOrCreate(
            ['variant_id' => $variant->id, 'batch_number' => $number],
            ['company_id' => $variant->company_id, 'expiry_date' => $expiry ?: null],
        );
    }
}
