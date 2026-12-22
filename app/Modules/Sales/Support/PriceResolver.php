<?php

namespace App\Modules\Sales\Support;

use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Inventory\Support\StockLedger;
use App\Modules\Sales\Models\CustomerPrice;
use App\Modules\Sales\Models\PriceBreak;
use App\Modules\Sales\Models\PriceLevel;
use App\Modules\Sales\Models\PriceLevelPrice;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Selling price of an item for a customer, first match wins:
 * 1. the customer's special price (still valid), 2. the item's price in the customer's level,
 * 3. the level's general discount, 4. the base price.
 * A quantity price break (5+ cartons) replaces the base price before discounts are taken off it.
 * A price set for a specific unit (Carton) wins over one per base unit, which is multiplied by the unit's size.
 * Discounts are always off the base price of that unit.
 */
final class PriceResolver
{
    /** @var array<string, Collection<int, PriceLevelPrice>> level:variant => prices */
    private array $levelPrices = [];

    /** @var array<int, Collection<int, PriceBreak>> variant => breaks */
    private array $breaks = [];

    /**
     * Load the quantity breaks of these items in one query.
     *
     * @param  iterable<int>  $variantIds
     */
    public function preloadBreaks(iterable $variantIds): self
    {
        $variantIds = collect($variantIds);
        $found = PriceBreak::query()->whereIn('variant_id', $variantIds)->get()->groupBy('variant_id');
        foreach ($variantIds as $id) {
            $this->breaks[$id] = $found[$id] ?? collect();
        }

        return $this;
    }

    /**
     * Quantity breaks of an item that apply to this unit, lowest quantity first, as [min quantity in this unit, price per unit].
     *
     * @return list<array{0: float, 1: float}>
     */
    public function breaksFor(ProductVariant $variant, ProductUnit $unit): array
    {
        $factor = max(1, (int) $unit->factor);
        $breaks = $this->breaks[$variant->id] ??= PriceBreak::query()->where('variant_id', $variant->id)->get();
        $own = $breaks->where('unit_id', $unit->id);
        $rows = $own->isNotEmpty()
            ? $own->map(fn ($b) => [(float) $b->min_quantity, (float) $b->price])
            : $breaks->whereNull('unit_id')->map(fn ($b) => [ceil((float) $b->min_quantity / $factor), round((float) $b->price * $factor, 2)]);

        return $rows->sortBy(0)->values()->all();
    }

    /**
     * Load the item prices of these levels and items in one query, for tables of many prices.
     *
     * @param  iterable<int>  $levelIds
     * @param  iterable<int>  $variantIds
     */
    public function preload(iterable $levelIds, iterable $variantIds): self
    {
        $levelIds = collect($levelIds);
        $variantIds = collect($variantIds);
        $found = PriceLevelPrice::query()->whereIn('price_level_id', $levelIds)->whereIn('variant_id', $variantIds)->get()
            ->groupBy(fn ($p) => $p->price_level_id.':'.$p->variant_id);
        foreach ($levelIds as $levelId) {
            foreach ($variantIds as $variantId) {
                $this->levelPrices[$levelId.':'.$variantId] = $found[$levelId.':'.$variantId] ?? collect();
            }
        }

        return $this;
    }

    public function quote(ProductVariant $variant, ProductUnit $unit, ?CustomerProfile $profile = null, ?CarbonInterface $on = null, float $quantity = 1): PriceQuote
    {
        $profile?->loadMissing('priceLevel');

        return $this->level($variant, $unit, $profile?->priceLevel, $profile ? $this->special($variant, $profile, $on) : collect(), $quantity);
    }

    /**
     * Price in a level, without customer prices (for the product page).
     */
    public function forLevel(ProductVariant $variant, ProductUnit $unit, PriceLevel $level): PriceQuote
    {
        return $this->level($variant, $unit, $level, collect());
    }

    /**
     * @param  Collection<int, CustomerPrice>  $special
     */
    private function level(ProductVariant $variant, ProductUnit $unit, ?PriceLevel $level, $special, float $quantity = 1): PriceQuote
    {
        $factor = max(1, (int) $unit->factor);
        $list = round((float) $variant->price * $factor, 2);
        $base = $list;
        $breakNote = null;
        foreach ($this->breaksFor($variant, $unit) as [$min, $price]) {
            if ($quantity + 0.0005 >= $min && $price < $base) {
                $base = $price;
                $breakNote = StockLedger::qty($min).'+ '.$unit->name;
            }
        }

        if ($rule = $this->pick($special, $unit)) {
            return new PriceQuote($this->apply($rule, $base, $factor), $list, 'customer', PriceRule::describe($rule->type, $rule->value).($rule->valid_until ? ' until '.$rule->valid_until->format('j M Y') : ''));
        }

        if (! $level || ! $level->active) {
            return $this->plain($base, $list, $breakNote);
        }

        $levelPrices = $this->levelPrices[$level->id.':'.$variant->id]
            ?? PriceLevelPrice::query()->where('price_level_id', $level->id)->where('variant_id', $variant->id)->get();
        if ($rule = $this->pick($levelPrices, $unit)) {
            return new PriceQuote($this->apply($rule, $base, $factor), $list, 'level', $level->name.' · '.PriceRule::describe($rule->type, $rule->value));
        }

        if ((float) $level->discount_percent > 0) {
            return new PriceQuote(PriceRule::apply('discount', (float) $level->discount_percent, $base), $list, 'level_rule', $level->name.' · '.PriceRule::percent($level->discount_percent).' off'.($breakNote ? " the {$breakNote} price" : ''));
        }

        return $this->plain($base, $list, $breakNote);
    }

    private function plain(float $base, float $list, ?string $breakNote): PriceQuote
    {
        return $breakNote ? new PriceQuote($base, $list, 'break', $breakNote) : new PriceQuote($base, $list, 'base');
    }

    /**
     * @return Collection<int, CustomerPrice>
     */
    private function special(ProductVariant $variant, CustomerProfile $profile, ?CarbonInterface $on)
    {
        $day = ($on ?? today())->toDateString();

        return CustomerPrice::query()->where('company_id', $profile->company_id)->where('customer_id', $profile->customer_id)->where('variant_id', $variant->id)
            ->where(fn ($q) => $q->whereNull('valid_until')->orWhereDate('valid_until', '>=', $day))->get();
    }

    /**
     * @param  iterable<CustomerPrice|PriceLevelPrice>  $rules
     */
    private function pick(iterable $rules, ProductUnit $unit): CustomerPrice|PriceLevelPrice|null
    {
        $perBase = null;
        foreach ($rules as $rule) {
            if ((int) $rule->unit_id === (int) $unit->id) {
                return $rule;
            }
            if ($rule->unit_id === null) {
                $perBase = $rule;
            }
        }

        return $perBase;
    }

    private function apply(CustomerPrice|PriceLevelPrice $rule, float $base, int $factor): float
    {
        $value = (float) $rule->value;

        // A fixed price per base unit scales with the unit; a fixed price for this unit is used as it is.
        if ($rule->type === 'fixed' && $rule->unit_id === null) {
            $value *= $factor;
        }

        return PriceRule::apply($rule->type, $value, $base);
    }
}
