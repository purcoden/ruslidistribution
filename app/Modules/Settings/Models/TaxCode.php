<?php

namespace App\Modules\Settings\Models;

use App\Modules\Organization\Models\Company;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A tax code chosen per product (GST 10%, GST-free). Ignored while the company isn't registered for GST.
 * Codes are deactivated rather than deleted, because products and documents will point at them.
 */
#[Fillable(['code', 'name', 'rate', 'active'])]
class TaxCode extends Model
{
    /** Created with every new company. */
    public const DEFAULTS = [
        ['code' => 'GST', 'name' => 'GST', 'rate' => 10],
        ['code' => 'FRE', 'name' => 'GST-free', 'rate' => 0],
    ];

    protected function casts(): array
    {
        return [
            'rate' => 'decimal:2',
            'active' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('active', true);
    }

    public function rateLabel(): string
    {
        return self::formatRate($this->rate);
    }

    /**
     * "10%", "0%", "12.5%".
     */
    public static function formatRate(mixed $rate): string
    {
        return rtrim(rtrim(number_format((float) $rate, 2, '.', ''), '0'), '.').'%';
    }
}
