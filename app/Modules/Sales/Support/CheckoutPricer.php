<?php

namespace App\Modules\Sales\Support;

use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Organization\Models\Company;
use App\Modules\Sales\Models\PromoCode;
use App\Modules\Settings\Models\TaxCode;

/**
 * Prices a whole order: lines (with a promo code or counter discount) plus the delivery fee.
 * Totals include the fee and its GST. Every address is a delivery of its own, with its own fee (DeliveryRules).
 */
final class CheckoutPricer
{
    public const DELIVERY_METHODS = ['delivery' => 'Delivery', 'pickup' => 'Warehouse pick-up'];

    public function __construct(private readonly OrderPricer $pricer) {}

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  array{promo_code?: ?string, delivery_method?: ?string, discount_percent?: float, discount_source?: string, places?: array<int, array{suburb?: ?string, postcode?: ?string}>, points?: int, points_balance?: int, promotions?: list<int>}  $options
     *                                                                                                                                                                                                                                                             places: where each destination is, by position. points: how many the customer wants to use of points_balance. promotions: the ones the order already has.
     * @return array<string, mixed>
     */
    public function price(Company $company, ?CustomerProfile $profile, array $lines, ?int $exceptOrderId = null, array $options = [], bool $lockPromo = false): array
    {
        $promo = null;
        $promoError = null;
        $percent = (float) ($options['discount_percent'] ?? 0);
        $source = $options['discount_source'] ?? 'discount';
        $note = null;

        $code = PromoCode::normalise($options['promo_code'] ?? null);
        if ($code !== '') {
            $plain = $this->pricer->price($company, $profile, $lines, $exceptOrderId, keepPromotions: $options['promotions'] ?? []);
            $promo = PromoCode::query()->where('company_id', $company->id)->where('code', $code)->when($lockPromo, fn ($q) => $q->lockForUpdate())->first();
            $promoError = $promo ? $promo->refusal($plain['subtotal']) : 'This promo code doesn’t exist.';
            if ($promoError === null) {
                $percent = (float) $promo->percent;
                $source = 'promo';
                $note = "Promo {$promo->code}";
            } else {
                $promo = null;
            }
        }

        $priced = $this->pricer->price($company, $profile, $lines, $exceptOrderId, true, $percent, $source, $note, $options['promotions'] ?? []);

        $method = array_key_exists($options['delivery_method'] ?? '', self::DELIVERY_METHODS) ? $options['delivery_method'] : 'delivery';
        $rate = self::gstRate($company);
        // Goods the way the company shows its prices: with GST in them or without.
        $shown = $company->prices_include_gst ? 'total' : 'net';
        $deliveries = collect($priced['lines'])->groupBy('destination')->sortKeys()->map(function ($lines, $i) use ($company, $method, $rate, $shown, $options) {
            $goods = round($lines->sum($shown), 2);
            $quote = $method === 'delivery'
                ? DeliveryRules::quote($company, $goods, $company->isWholesale() ? $lines->sum('cartons') : $lines->sum('quantity'), $options['places'][$i] ?? null)
                : ['fee' => 0.0, 'km' => null, 'reason' => null];
            $amounts = OrderPricer::amounts(1, $quote['fee'], $rate, true);

            return ['goods' => $goods, 'fee' => $amounts['net'], 'gst' => $amounts['gst'], 'km' => $quote['km'], 'reason' => $quote['reason']];
        })->all();
        [$priced, $points] = $this->usePoints($company, $priced, $shown, (int) ($options['points'] ?? 0), (int) ($options['points_balance'] ?? 0));
        $feeNet = round(array_sum(array_column($deliveries, 'fee')), 2);
        $feeGst = round(array_sum(array_column($deliveries, 'gst')), 2);

        return array_merge($priced, [
            'goods_subtotal' => $priced['subtotal'],
            'subtotal' => round($priced['subtotal'] + $feeNet, 2),
            'gst' => round($priced['gst'] + $feeGst, 2),
            'total' => round($priced['total'] + $feeNet + $feeGst, 2),
            'delivery_method' => $method,
            'delivery_fee' => $feeNet,
            'delivery_gst' => $feeGst,
            'deliveries' => $deliveries,
            'discount_percent' => $percent,
            'points' => $points,
            'promo' => $code === '' ? null : ['code' => $code, 'valid' => $promo !== null, 'label' => $promo?->label(), 'error' => $promoError, 'model' => $promo],
        ]);
    }

    /**
     * Takes points off the goods, spread over the lines so each keeps its own GST. The delivery fee is paid in money.
     *
     * @param  array<string, mixed>  $priced
     * @return array{0: array<string, mixed>, 1: array{usable: int, used: int, amount: float, earns: int}}
     */
    private function usePoints(Company $company, array $priced, string $shown, int $wanted, int $balance): array
    {
        $goods = array_map(fn ($line) => (float) $line[$shown], $priced['lines']);
        $usable = Points::usable($company, $balance, array_sum($goods));
        $used = min(max(0, $wanted), $usable);
        if ($used < (int) $company->points_min_redeem) {
            $used = 0;
        }
        $amount = Points::worth($company, $used);

        foreach (Points::spread($amount, $goods) as $i => $share) {
            $line = $priced['lines'][$i];
            $priced['lines'][$i] = ['points_discount' => $share] + ($share > 0 ? OrderPricer::amounts($line['quantity'], $line['unit_price'], $line['tax_rate'], (bool) $company->prices_include_gst, $share + $line['deal_discount']) : []) + $line;
        }
        foreach (['subtotal' => 'net', 'gst' => 'gst', 'total' => 'total'] as $sum => $column) {
            $priced[$sum] = round(array_sum(array_column($priced['lines'], $column)), 2);
        }

        return [$priced, ['usable' => $usable, 'used' => $used, 'amount' => $amount, 'earns' => Points::earned($company, array_sum($goods) - $amount)]];
    }

    public static function gstRate(Company $company): float
    {
        if (! $company->gst_registered) {
            return 0.0;
        }

        return (float) (TaxCode::query()->where('company_id', $company->id)->where('code', 'GST')->value('rate') ?? 10);
    }
}
