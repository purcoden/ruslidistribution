<?php

namespace App\Modules\Sales\Support;

/**
 * A selling price for one unit of an item, and where it came from.
 */
final class PriceQuote
{
    public const SOURCES = ['customer' => 'Special price', 'level' => 'Level price', 'level_rule' => 'Level discount', 'break' => 'Quantity price', 'sale' => 'Sale price', 'base' => 'Base price', 'promo' => 'Promo code', 'discount' => 'Counter discount'];

    public function __construct(
        public readonly float $price,
        public readonly float $base,
        public readonly string $source,
        public readonly ?string $detail = null,
    ) {}

    public function label(): string
    {
        return self::SOURCES[$this->source].($this->detail ? " · {$this->detail}" : '');
    }
}
