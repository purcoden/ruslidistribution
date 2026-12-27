<?php

namespace App\Modules\Sales\Support;

use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Inventory\Support\StockLedger;
use App\Modules\Organization\Models\Company;
use App\Support\Money;
use Illuminate\Validation\ValidationException;

/**
 * Works out price, GST and totals of order lines on the server. The browser only shows what this returns.
 *
 * A line is typed as variant_id, unit_id (empty = base unit), quantity and an optional price. A price that
 * differs from the quoted one is a manual price. Prices follow the company's GST mode: with "prices include
 * GST" a price is the GST-inclusive figure, otherwise GST is added on top. Without GST registration no GST is charged.
 */
final class OrderPricer
{
    public function __construct(private readonly PriceResolver $resolver = new PriceResolver) {}

    /**
     * @param  list<array<string, mixed>>  $input
     *                                             A discount (promo code or counter discount) takes that percentage off every quoted price; a typed price is kept as typed.
     * @return array{lines: list<array<string, mixed>>, subtotal: float, gst: float, total: float, below_cost: list<string>, list_subtotal: float, discount: float}
     */
    public function price(Company $company, ?CustomerProfile $profile, array $input, ?int $exceptOrderId = null, bool $stockOnly = true, float $discountPercent = 0, string $discountSource = 'promo', ?string $discountNote = null): array
    {
        $discountPercent = max(0.0, min(100.0, $discountPercent));
        $ids = collect($input)->pluck('variant_id')->filter()->unique()->values()->all();
        $variants = ProductVariant::query()->where('company_id', $company->id)->whereIn('id', $ids)
            ->with(['product.units', 'product.taxCode'])->get()->keyBy('id');
        $availability = Availability::for($company->id, $ids, $exceptOrderId);

        // Quantity prices go by the whole order: an item split over two addresses still earns its volume price.
        $ordered = [];
        foreach ($input as $row) {
            if (($variant = $variants->get((int) ($row['variant_id'] ?? 0))) && ($unit = $this->unit($variant, $row['unit_id'] ?? null))) {
                $ordered[$unit->id][$variant->id] = ($ordered[$unit->id][$variant->id] ?? 0) + max(0, round((float) ($row['quantity'] ?? 0), 3));
            }
        }

        $lines = [];
        $errors = [];
        $belowCost = [];

        foreach (array_values($input) as $i => $row) {
            $variant = $variants->get((int) ($row['variant_id'] ?? 0));
            if (! $variant || ! $variant->product->active) {
                $errors["lines.{$i}.variant_id"] = 'Choose an active item.';

                continue;
            }
            if ($stockOnly && $variant->product->type !== 'stock') {
                $errors["lines.{$i}.variant_id"] = "{$variant->sku} is a service and can't be ordered here.";

                continue;
            }

            $unit = $this->unit($variant, $row['unit_id'] ?? null);
            if (! $unit) {
                $errors["lines.{$i}.unit_id"] = "{$variant->sku}: choose one of its units.";

                continue;
            }

            $quantity = round((float) ($row['quantity'] ?? 0), 3);
            if ($quantity <= 0) {
                $errors["lines.{$i}.quantity"] = "{$variant->sku}: enter a quantity above 0.";

                continue;
            }

            $quote = $this->resolver->quote($variant, $unit, $profile, null, max(0.001, $ordered[$unit->id][$variant->id]));
            $typed = isset($row['price']) && $row['price'] !== '' && $row['price'] !== null;
            $discounted = $discountPercent > 0 && ! $typed ? round($quote->price * (1 - $discountPercent / 100), 2) : null;
            $price = $typed ? round((float) $row['price'], 2) : ($discounted ?? $quote->price);
            $manual = $typed && abs($price - $quote->price) > 0.004;
            $rate = $company->gst_registered ? (float) ($variant->product->taxCode?->rate ?? 0) : 0.0;
            $amounts = self::amounts($quantity, $price, $rate, (bool) $company->prices_include_gst);

            $cost = StockLedger::costOf($variant) * $unit->factor;
            $netUnit = $company->gst_registered && $company->prices_include_gst ? $price * 100 / (100 + $rate) : $price;
            if ($cost > 0 && $netUnit < $cost - 0.005) {
                $belowCost[] = "{$variant->sku} is priced below cost";
            }

            $base = round($quantity * $unit->factor, 3);
            $stock = $availability[$variant->id];

            $lines[] = [
                'variant_id' => $variant->id, 'unit_id' => ($row['unit_id'] ?? null) ? $unit->id : null,
                'sku' => $variant->sku, 'description' => $variant->product->name.($variant->optionLabel() ? ' · '.$variant->optionLabel() : ''),
                'unit_name' => $unit->name, 'unit_factor' => (int) $unit->factor, 'quantity' => $quantity, 'quantity_base' => $base,
                'unit_price' => $price, 'list_price' => $quote->price, 'price_source' => $manual ? 'manual' : ($discounted !== null ? $discountSource : $quote->source),
                'price_note' => $manual ? 'Price changed by hand (quoted '.Money::format($quote->price).')'
                    : ($discounted !== null ? ($discountNote ?? PriceQuote::SOURCES[$discountSource]).' · '.PriceRule::percent($discountPercent).' off '.Money::format($quote->price) : $quote->label()),
                'base_price' => $quote->base,
                'tax_rate' => $rate, 'unit_cost' => round(StockLedger::costOf($variant), 4),
                'net' => $amounts['net'], 'gst' => $amounts['gst'], 'total' => $amounts['total'],
                'destination' => (int) ($row['destination'] ?? 0),
                // In its largest unit, so 20 loose packs count as one carton of 20.
                'cartons' => $base / max(1, (int) $variant->product->units->max('factor')),
                'on_hand' => $stock['on_hand'], 'available' => $stock['available'],
            ];
            // Later lines of the same item see less stock.
            $availability[$variant->id]['available'] = round($stock['available'] - $base, 3);
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => 'Add at least one item.']);
        }

        return [
            'lines' => $lines,
            'subtotal' => round(array_sum(array_column($lines, 'net')), 2),
            'gst' => round(array_sum(array_column($lines, 'gst')), 2),
            'total' => round(array_sum(array_column($lines, 'total')), 2),
            'below_cost' => array_values(array_unique($belowCost)),
            'list_subtotal' => round(array_sum(array_map(fn ($l) => self::amounts($l['quantity'], $l['base_price'], $l['tax_rate'], (bool) $company->prices_include_gst)['net'], $lines)), 2),
            'discount' => round(array_sum(array_map(fn ($l) => self::amounts($l['quantity'], $l['list_price'], $l['tax_rate'], (bool) $company->prices_include_gst)['net'] - $l['net'], $lines)), 2),
        ];
    }

    /**
     * @param  float  $discount  an amount off the line, in the same terms as the price (with or without GST)
     * @return array{net: float, gst: float, total: float}
     */
    public static function amounts(float $quantity, float $price, float $rate, bool $includesGst, float $discount = 0): array
    {
        $gross = max(0.0, round($quantity * $price - $discount, 2));

        if ($rate <= 0) {
            return ['net' => $gross, 'gst' => 0.0, 'total' => $gross];
        }

        if ($includesGst) {
            $gst = round($gross * $rate / (100 + $rate), 2);

            return ['net' => round($gross - $gst, 2), 'gst' => $gst, 'total' => $gross];
        }

        $gst = round($gross * $rate / 100, 2);

        return ['net' => $gross, 'gst' => $gst, 'total' => round($gross + $gst, 2)];
    }

    private function unit(ProductVariant $variant, mixed $unitId): ?ProductUnit
    {
        $units = $variant->product->units;

        return $unitId ? $units->firstWhere('id', (int) $unitId) : $units->firstWhere('factor', 1);
    }
}
