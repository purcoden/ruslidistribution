<?php

namespace App\Modules\Sales\Support;

use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Sales\Models\CustomerPrice;
use App\Modules\Sales\Models\PriceLevelPrice;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The item price rows of a level or customer, as sent by the price editor.
 */
final class PriceLines
{
    /**
     * @return list<array{variant_id: int, unit_id: int|null, type: string, value: string, valid_until?: string|null}>
     */
    public static function validated(Request $request, int $companyId, bool $withDates): array
    {
        $data = $request->validate([
            'prices' => ['nullable', 'array', 'max:2000'],
            'prices.*.variant_id' => ['required', 'integer', Rule::exists('product_variants', 'id')->where('company_id', $companyId)],
            'prices.*.unit_id' => ['nullable', 'integer'],
            'prices.*.type' => ['required', Rule::in(array_keys(PriceRule::TYPES))],
            'prices.*.value' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999'],
            'prices.*.valid_until' => $withDates ? ['nullable', 'date'] : ['prohibited'],
        ], [
            'prices.*.value.required' => 'Enter a price or a discount on every row.',
            'prices.*.value.decimal' => 'Use up to 2 decimal places.',
        ]);

        $lines = collect($data['prices'] ?? [])->values();
        $units = ProductUnit::query()->whereIn('id', $lines->pluck('unit_id')->filter())->get()->keyBy('id');
        $variants = ProductVariant::query()->whereIn('id', $lines->pluck('variant_id'))->get(['id', 'sku', 'product_id'])->keyBy('id');
        $errors = [];
        $seen = [];

        foreach ($lines as $i => $line) {
            $variant = $variants[$line['variant_id']];
            $unitId = isset($line['unit_id']) ? (int) $line['unit_id'] : null;

            if ($unitId !== null && (int) ($units[$unitId]->product_id ?? 0) !== (int) $variant->product_id) {
                $errors["prices.{$i}.unit_id"] = "{$variant->sku}: choose one of its units.";
            }
            if ($line['type'] === 'discount' && (float) $line['value'] > 100) {
                $errors["prices.{$i}.value"] = "{$variant->sku}: a discount can’t be more than 100%.";
            }
            $key = $variant->id.':'.($unitId ?? 'base');
            if (isset($seen[$key])) {
                $errors["prices.{$i}.variant_id"] = "{$variant->sku} has two prices for the same unit.";
            }
            $seen[$key] = true;
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $lines->map(fn ($l) => [
            'variant_id' => (int) $l['variant_id'],
            'unit_id' => isset($l['unit_id']) ? (int) $l['unit_id'] : null,
            'type' => $l['type'],
            'value' => (string) $l['value'],
        ] + ($withDates ? ['valid_until' => $l['valid_until'] ?? null] : []))->all();
    }

    /**
     * Rows for the editor.
     *
     * @param  iterable<PriceLevelPrice|CustomerPrice>  $prices  with variant.product.units
     * @return list<array<string, mixed>>
     */
    public static function forEditor(iterable $prices): array
    {
        $rows = [];
        foreach ($prices as $p) {
            $rows[] = self::item($p->variant) + [
                'unit_id' => $p->unit_id ? (string) $p->unit_id : '',
                'type' => $p->type,
                'value' => (string) (float) $p->value,
                'valid_until' => $p instanceof CustomerPrice ? ($p->valid_until?->toDateString() ?? '') : '',
            ];
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    public static function item(ProductVariant $variant): array
    {
        return [
            'variant_id' => $variant->id,
            'sku' => $variant->sku,
            'name' => $variant->product->name.($variant->options ? ' · '.implode(' / ', $variant->options) : ''),
            'price' => (float) $variant->price,
            'units' => $variant->product->units->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'factor' => (int) $u->factor])->values()->all(),
        ];
    }
}
