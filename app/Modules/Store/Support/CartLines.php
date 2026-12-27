<?php

namespace App\Modules\Store\Support;

use App\Modules\Catalog\Models\ProductVariant;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Turns the shop's basket ({productId, unit: pack|carton, quantity}) into order lines, and priced lines back into totals.
 */
final class CartLines
{
    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.productId' => ['required', 'integer'],
            'items.*.unit' => ['required', 'in:pack,carton'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:100000'],
            // Which address of the checkout the item goes to, by position. Left out: the first.
            'items.*.destination' => ['nullable', 'integer', 'min:0', 'max:'.(ShipTo::MAX - 1)],
        ];
    }

    /**
     * @param  list<array{productId: int|string, unit: string, quantity: float|int|string}>  $items
     * @return list<array{variant_id: int, unit_id: int, quantity: float, destination: int}>
     */
    public static function toOrderLines(int $companyId, array $items): array
    {
        $variants = ProductVariant::query()->where('company_id', $companyId)->whereIn('id', collect($items)->pluck('productId')->map(fn ($id) => (int) $id))
            ->whereHas('product', fn ($q) => $q->where('web_visible', true))->with('product.units')->get()->keyBy('id');

        return collect($items)->values()->map(function ($item, $i) use ($variants) {
            $variant = $variants->get((int) $item['productId']);
            if (! $variant) {
                throw ValidationException::withMessages(["items.{$i}.productId" => 'One of the items is no longer available.']);
            }
            [$pack, $carton] = StorefrontPresenter::units($variant);

            return ['variant_id' => $variant->id, 'unit_id' => ($item['unit'] === 'carton' ? $carton : $pack)->id, 'quantity' => (float) $item['quantity'], 'destination' => (int) ($item['destination'] ?? 0)];
        })->all();
    }

    /**
     * Totals in the shape of the shop's CartTotals, plus each line's price.
     *
     * @param  array<string, mixed>  $priced
     * @param  list<array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    public static function totals(array $priced, array $items): array
    {
        $lines = [];
        $before = 0.0;
        $count = 0.0;
        foreach (array_values($priced['lines']) as $i => $line) {
            $item = $items[$i];
            $undiscounted = round((float) $line['list_price'] * (float) $line['quantity'], 2);
            $before += $undiscounted;
            $count += (float) $line['quantity'];
            $lines[] = [
                'productId' => (string) $line['variant_id'], 'unit' => $item['unit'], 'quantity' => (float) $line['quantity'],
                'unitPrice' => (float) $line['list_price'], 'paidUnitPrice' => (float) $line['unit_price'], 'lineTotal' => $undiscounted,
                'destination' => $line['destination'], 'priceNote' => $line['deal_label'] ? Str::beforeLast($line['price_note'], " · {$line['deal_label']}") : $line['price_note'], 'available' => $line['available'] ?? null,
                // The promotion on this line and what it takes off.
                'deal' => $line['deal_label'], 'dealAmount' => (float) $line['deal_discount'],
            ];
        }
        $before = round($before, 2);
        $baseSubtotal = (float) ($priced['list_subtotal'] ?? $before);
        $discount = round((float) ($priced['discount'] ?? 0), 2);
        $goods = (float) ($priced['goods_subtotal'] ?? $priced['subtotal']);

        return [
            'lines' => $lines,
            'totals' => [
                'itemCount' => $count,
                'totalCartonsEquivalent' => null,
                'subtotal' => $before,
                'baseSubtotal' => max($baseSubtotal, $before),
                'tierSavings' => round(max(0, $baseSubtotal - $before), 2),
                'discountAmount' => 0,
                'promoDiscountAmount' => $discount,
                'dealsAmount' => (float) ($priced['deals'] ?? 0),
                'taxableBase' => $goods,
                'pointsAmount' => (float) ($priced['points']['amount'] ?? 0),
                'ppnAmount' => (float) $priced['gst'],
                // The fee as the customer pays it, with its GST, which is part of ppnAmount too.
                'shippingFee' => round((float) ($priced['delivery_fee'] ?? 0) + (float) ($priced['delivery_gst'] ?? 0), 2),
                'shippingGst' => (float) ($priced['delivery_gst'] ?? 0),
                'grandTotal' => (float) $priced['total'],
            ],
            // Goods and delivery fee (with GST) per address, and why a free one is free.
            'deliveries' => collect($priced['deliveries'] ?? [])->map(fn ($d, $i) => ['destination' => $i, 'goods' => $d['goods'], 'fee' => round($d['fee'] + $d['gst'], 2), 'reason' => $d['reason']])->values()->all(),
            // "Add 1 more" for a promotion that is almost reached.
            'dealHints' => array_map(fn ($h) => ['label' => $h['label'], 'missing' => $h['missing'], 'productIds' => array_values(array_unique(array_map(fn ($i) => $lines[$i]['productId'], $h['lines'])))], $priced['deal_hints'] ?? []),
            // How many points this basket can use, what it uses now, and what it earns once paid.
            'points' => $priced['points'] ?? null,
            'promo' => isset($priced['promo']) && $priced['promo'] ? collect($priced['promo'])->except('model')->all() + ['discountAmount' => $discount] : null,
        ];
    }
}
