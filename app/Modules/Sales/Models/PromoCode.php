<?php

namespace App\Modules\Sales\Models;

use App\Support\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A code customers type at checkout for a percentage off every line of the order.
 */
#[Fillable(['code', 'description', 'percent', 'min_subtotal', 'valid_from', 'valid_until', 'max_uses', 'active'])]
class PromoCode extends Model
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return [
            'percent' => 'decimal:2', 'min_subtotal' => 'decimal:2', 'valid_from' => 'date', 'valid_until' => 'date',
            'max_uses' => 'integer', 'used_count' => 'integer', 'active' => 'boolean',
        ];
    }

    public static function normalise(?string $code): string
    {
        return mb_strtoupper(preg_replace('/\s+/', '', (string) $code));
    }

    public static function lookup(int $companyId, ?string $code): ?self
    {
        $code = self::normalise($code);

        return $code === '' ? null : self::query()->where('company_id', $companyId)->where('code', $code)->first();
    }

    /**
     * Why the code can't be used on an order of this size today, or null when it can.
     */
    public function refusal(float $subtotal): ?string
    {
        return match (true) {
            ! $this->active => 'This promo code is no longer active.',
            $this->valid_from && $this->valid_from->isFuture() => 'This promo code isn’t valid yet.',
            $this->valid_until && $this->valid_until->copy()->endOfDay()->isPast() => 'This promo code has expired.',
            $this->max_uses !== null && $this->used_count >= $this->max_uses => 'This promo code has been used up.',
            $this->min_subtotal !== null && $subtotal < (float) $this->min_subtotal => 'This promo code needs an order of at least A$'.number_format((float) $this->min_subtotal, 2).' before GST.',
            default => null,
        };
    }

    public function label(): string
    {
        return $this->description ?: rtrim(rtrim(number_format((float) $this->percent, 2), '0'), '.').'% off';
    }
}
