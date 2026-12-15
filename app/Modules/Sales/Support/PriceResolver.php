<?php

namespace App\Modules\Sales\Support;

use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Sales\Models\CustomerPrice;
use App\Modules\Sales\Models\PriceLevel;
use App\Modules\Sales\Models\PriceLevelPrice;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Selling price of an item for a customer, first match wins:
 * 1. the customer's special price (still valid), 2. the item's price in the customer's level,
 * 3. the level's general discount, 4. the base price.
 * A price set for a specific unit (Carton) wins over one per base unit, which is multiplied by the unit's size.
 * Discounts are always off the base price of that unit.
 */
final class PriceResolver
{
    /** @var array<string, Collection<int, PriceLevelPrice>> level:variant => prices */
    private array $levelPrices = [];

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

    public function quote(ProductVariant $variant, ProductUnit $unit, ?CustomerProfile $profile = null, ?CarbonInterface $on = null): PriceQuote
    {
        $profile?->loadMissing('priceLevel');

        return $this->level($variant, $unit, $profile?->priceLevel, $profile ? $this->special($variant, $profile, $on) : collect());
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
    private function level(ProductVariant $variant, ProductUnit $unit, ?PriceLevel $level, $special): PriceQuote
    {
        $factor = max(1, (int) $unit->factor);
        $base = round((float) $variant->price * $factor, 2);

        if ($rule = $this->pick($special, $unit)) {
            return new PriceQuote($this->apply($rule, $base, $factor), $base, 'customer', PriceRule::describe($rule->type, $rule->value).($rule->valid_until ? ' until '.$rule->valid_until->format('j M Y') : ''));
        }

        if (! $level || ! $level->active) {
            return new PriceQuote($base, $base, 'base');
        }

        $levelPrices = $this->levelPrices[$level->id.':'.$variant->id]
            ?? PriceLevelPrice::query()->where('price_level_id', $level->id)->where('variant_id', $variant->id)->get();
        if ($rule = $this->pick($levelPrices, $unit)) {
            return new PriceQuote($this->apply($rule, $base, $factor), $base, 'level', $level->name.' · '.PriceRule::describe($rule->type, $rule->value));
        }

        if ((float) $level->discount_percent > 0) {
            return new PriceQuote(PriceRule::apply('discount', (float) $level->discount_percent, $base), $base, 'level_rule', $level->name.' · '.PriceRule::percent($level->discount_percent).' off');
        }

        return new PriceQuote($base, $base, 'base');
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
