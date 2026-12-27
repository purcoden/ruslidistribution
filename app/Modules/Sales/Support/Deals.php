<?php

namespace App\Modules\Sales\Support;

use App\Modules\Sales\Models\Promotion;
use Illuminate\Support\Collection;

/**
 * Works out what the running promotions take off the lines of an order. An item counts for one promotion: the one
 * that saves the customer most. Quantities add up over the lines, so an item split over two addresses still counts
 * as one; packs and cartons are counted apart. The amount comes off the lines, their prices stay as they are.
 */
final class Deals
{
    /**
     * @param  Collection<int, Promotion>  $promotions
     * @param  array<int, array<string, mixed>>  $lines  product_id, category_id, unit_factor, unit_price, quantity; typed prices left out
     * @return array{lines: array<int, array{promotion: Promotion, discount: float}>, hints: list<array{promotion: Promotion, missing: int, lines: list<int>}>}
     */
    public static function apply(Collection $promotions, array $lines): array
    {
        $given = [];
        $hints = [];

        while ($lines !== [] && $promotions->isNotEmpty()) {
            $best = null;
            foreach ($promotions as $promotion) {
                $covered = array_filter($lines, fn ($l) => $promotion->covers($l['product_id'], $l['category_id'], $l['unit_factor']));
                $found = self::discounts($promotion, $covered);
                if (array_sum($found['discounts']) > ($best ? array_sum($best['discounts']) : 0) + 0.004) {
                    $best = $found + ['promotion' => $promotion];
                }
            }
            if (! $best) {
                break;
            }
            foreach ($best['used'] as $i) {
                if (($best['discounts'][$i] ?? 0) > 0) {
                    $given[$i] = ['promotion' => $best['promotion'], 'discount' => $best['discounts'][$i]];
                }
                unset($lines[$i]);
            }
            foreach ($best['short'] as $short) {
                if (array_intersect($short['lines'], $best['used'])) {
                    $hints[] = $short + ['promotion' => $best['promotion']];
                }
            }
        }

        // What is left could still get a deal with a few more.
        foreach ($promotions as $promotion) {
            $covered = array_filter($lines, fn ($l) => $promotion->covers($l['product_id'], $l['category_id'], $l['unit_factor']));
            foreach (self::discounts($promotion, $covered)['short'] as $short) {
                $hints[] = $short + ['promotion' => $promotion];
                $lines = array_diff_key($lines, array_flip($short['lines']));
            }
        }

        return ['lines' => $given, 'hints' => $hints];
    }

    /**
     * What one promotion takes off these lines, which lines it used, and where a few more items would bring more.
     *
     * @param  array<int, array<string, mixed>>  $lines
     * @return array{discounts: array<int, float>, used: list<int>, short: list<array{missing: int, lines: list<int>}>}
     */
    private static function discounts(Promotion $promotion, array $lines): array
    {
        $discounts = [];
        $used = [];
        $short = [];

        if ($promotion->kind === 'percent') {
            foreach ($lines as $i => $line) {
                $discounts[$i] = round($line['unit_price'] * $line['quantity'] * (float) $promotion->percent / 100, 2);
                $used[] = $i;
            }

            return ['discounts' => $discounts, 'used' => $used, 'short' => []];
        }

        $groups = [];
        foreach ($lines as $i => $line) {
            $groups[$line['unit_factor'].($promotion->same_product ? ':'.$line['product_id'] : '')][$i] = $line;
        }
        $timesLeft = $promotion->max_times ?? PHP_INT_MAX;

        foreach ($groups as $group) {
            $count = (int) array_sum(array_map(fn ($l) => floor($l['quantity'] + 0.0005), $group));
            if ($count < 1 || $timesLeft < 1) {
                continue;
            }
            // One round of the deal: buy X and get Y, or N items for the price.
            $size = $promotion->buy_quantity + ($promotion->kind === 'buy_get' ? $promotion->get_quantity : 0);
            $rounds = min($timesLeft, intdiv($count, $size));
            $left = $count - $rounds * $size;
            $timesLeft -= $rounds;

            if ($promotion->kind === 'buy_get') {
                $cheaper = $rounds * $promotion->get_quantity;
                if ($timesLeft > 0 && $left > $promotion->buy_quantity) {
                    // Part of the last round: 2 of "buy 1, get 2" already gets one.
                    $cheaper += $left - $promotion->buy_quantity;
                }
                $found = [];
                foreach (self::take($group, $cheaper, cheapest: true) as $i => $units) {
                    $found[$i] = round($units * round($group[$i]['unit_price'] * (float) $promotion->percent / 100, 2), 2);
                }
            } else {
                $taken = self::take($group, $rounds * $size, cheapest: false);
                $normal = array_map(fn ($units, $i) => round($units * $group[$i]['unit_price'], 2), $taken, array_keys($taken));
                $saving = round(array_sum($normal) - $rounds * (float) $promotion->bundle_price, 2);
                $found = $saving > 0 ? array_combine(array_keys($taken), Points::spread($saving, $normal)) : [];
            }

            $discounts += $found;
            if (array_sum($found) > 0) {
                array_push($used, ...array_keys($group));
            }
            // A set of N only helps when it beats the normal price.
            $dearest = max(array_column($group, 'unit_price'));
            if ($left > 0 && $timesLeft > 0 && ($promotion->kind === 'buy_get' || (float) $promotion->bundle_price < $size * $dearest)) {
                $short[] = ['missing' => $size - $left, 'lines' => array_keys($group)];
            }
        }

        return ['discounts' => $discounts, 'used' => $used, 'short' => $short];
    }

    /**
     * Picks this many units from the lines, by price.
     *
     * @param  array<int, array<string, mixed>>  $lines
     * @return array<int, int> line => units
     */
    private static function take(array $lines, int $units, bool $cheapest): array
    {
        uasort($lines, fn ($a, $b) => $cheapest ? $a['unit_price'] <=> $b['unit_price'] : $b['unit_price'] <=> $a['unit_price']);
        $taken = [];
        foreach ($lines as $i => $line) {
            $take = min($units, (int) floor($line['quantity'] + 0.0005));
            if ($take > 0) {
                $taken[$i] = $take;
                $units -= $take;
            }
        }

        return $taken;
    }
}
