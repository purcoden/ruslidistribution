<?php

namespace App\Modules\Sales\Support;

use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Organization\Models\Company;
use App\Modules\Sales\Models\PromoCode;
use App\Modules\Settings\Models\TaxCode;

/**
 * Prices a whole order: lines (with a promo code or counter discount) plus the delivery fee.
 * Totals include the fee and its GST. Every address is a delivery of its own: it pays the fee unless the
 * goods going there reach the free delivery amount.
 */
final class CheckoutPricer
{
    public const DELIVERY_METHODS = ['delivery' => 'Delivery', 'pickup' => 'Warehouse pick-up'];

    public function __construct(private readonly OrderPricer $pricer) {}

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  array{promo_code?: ?string, delivery_method?: ?string, discount_percent?: float, discount_source?: string}  $options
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
            $plain = $this->pricer->price($company, $profile, $lines, $exceptOrderId);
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

        $priced = $this->pricer->price($company, $profile, $lines, $exceptOrderId, true, $percent, $source, $note);

        $method = array_key_exists($options['delivery_method'] ?? '', self::DELIVERY_METHODS) ? $options['delivery_method'] : 'delivery';
        $deliveries = collect($priced['lines'])->groupBy('destination')->sortKeys()->map(function ($lines) use ($company, $method) {
            $goods = round($lines->sum('net'), 2);
            [$fee, $gst] = $this->deliveryFee($company, $method, $goods);

            return ['goods' => $goods, 'fee' => $fee, 'gst' => $gst];
        })->all();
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
            'promo' => $code === '' ? null : ['code' => $code, 'valid' => $promo !== null, 'label' => $promo?->label(), 'error' => $promoError, 'model' => $promo],
        ]);
    }

    /**
     * Net fee and its GST. The fee is entered the way the company enters prices (with or without GST).
     *
     * @return array{0: float, 1: float}
     */
    public function deliveryFee(Company $company, string $method, float $goodsSubtotal): array
    {
        $fee = (float) ($company->delivery_fee ?? 0);
        if ($method !== 'delivery' || $fee <= 0 || $goodsSubtotal <= 0) {
            return [0.0, 0.0];
        }
        if ($company->free_delivery_over !== null && $goodsSubtotal >= (float) $company->free_delivery_over) {
            return [0.0, 0.0];
        }
        $amounts = OrderPricer::amounts(1, $fee, self::gstRate($company), (bool) $company->prices_include_gst);

        return [$amounts['net'], $amounts['gst']];
    }

    public static function gstRate(Company $company): float
    {
        if (! $company->gst_registered) {
            return 0.0;
        }

        return (float) (TaxCode::query()->where('company_id', $company->id)->where('code', 'GST')->value('rate') ?? 10);
    }
}
