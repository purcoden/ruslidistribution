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
     * @return array{lines: list<array<string, mixed>>, subtotal: float, gst: float, total: float, below_cost: list<string>}
     */
    public function price(Company $company, ?CustomerProfile $profile, array $input, ?int $exceptOrderId = null, bool $stockOnly = true): array
    {
        $ids = collect($input)->pluck('variant_id')->filter()->unique()->values()->all();
        $variants = ProductVariant::query()->where('company_id', $company->id)->whereIn('id', $ids)
            ->with(['product.units', 'product.taxCode'])->get()->keyBy('id');
        $availability = Availability::for($company->id, $ids, $exceptOrderId);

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

            $quote = $this->resolver->quote($variant, $unit, $profile);
            $price = isset($row['price']) && $row['price'] !== '' && $row['price'] !== null ? round((float) $row['price'], 2) : $quote->price;
            $manual = abs($price - $quote->price) > 0.004;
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
                'unit_price' => $price, 'list_price' => $quote->price, 'price_source' => $manual ? 'manual' : $quote->source,
                'price_note' => $manual ? 'Price changed by hand (quoted '.Money::format($quote->price).')' : $quote->label(),
                'tax_rate' => $rate, 'unit_cost' => round(StockLedger::costOf($variant), 4),
                'net' => $amounts['net'], 'gst' => $amounts['gst'], 'total' => $amounts['total'],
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
        ];
    }

    /**
     * @return array{net: float, gst: float, total: float}
     */
    public static function amounts(float $quantity, float $price, float $rate, bool $includesGst): array
    {
        $gross = round($quantity * $price, 2);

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
