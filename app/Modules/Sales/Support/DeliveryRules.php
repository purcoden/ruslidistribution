<?php

namespace App\Modules\Sales\Support;

use App\Modules\Organization\Models\Company;
use App\Support\Money;

/**
 * What a delivery costs. The fee is entered with GST in it. An address gets it free within a distance of where
 * deliveries start, from a number of cartons (items in the retail shops) or from an amount: whichever the company
 * filled in, any one of them or all together.
 */
final class DeliveryRules
{
    public const MATCH = ['any' => 'Any one of these is enough', 'all' => 'All of these together'];

    /**
     * The delivery's fee with GST in it, how far it goes, and why it is free.
     *
     * @param  array{suburb?: ?string, postcode?: ?string}|null  $to
     * @return array{fee: float, km: ?float, reason: ?string}
     */
    public static function quote(Company $company, float $goods, float $quantity, ?array $to): array
    {
        $fee = (float) ($company->delivery_fee ?? 0);
        $km = $company->free_delivery_km !== null && $to ? Distance::km(self::origin($company), $to) : null;
        if ($fee <= 0 || $goods <= 0) {
            return ['fee' => 0.0, 'km' => $km, 'reason' => null];
        }

        $met = [
            'km' => $km !== null && $km <= $company->free_delivery_km,
            'qty' => $quantity + 0.0005 >= (int) $company->free_delivery_min_qty,
            'over' => $goods + 0.004 >= (float) $company->free_delivery_over,
        ];
        $rules = self::rules($company);
        $passed = array_intersect_key($rules, array_filter($met));
        $free = $rules !== [] && ($company->free_delivery_match === 'all' ? count($passed) === count($rules) : $passed !== []);

        return ['fee' => $free ? 0.0 : $fee, 'km' => $km, 'reason' => $free ? 'Free '.self::join($company->free_delivery_match === 'all' ? $passed : array_slice($passed, 0, 1), 'and') : null];
    }

    /** "Free delivery within 25 km of Parramatta or with 5 or more cartons", or null when nothing makes it free. */
    public static function summary(Company $company): ?string
    {
        $rules = self::rules($company);
        // Don't promise a distance nobody can measure yet.
        if (isset($rules['km']) && ! Distance::locate(self::origin($company))) {
            $rules = $company->free_delivery_match === 'all' ? [] : array_diff_key($rules, ['km' => true]);
        }
        if ((float) ($company->delivery_fee ?? 0) <= 0 || $rules === []) {
            return null;
        }

        return 'Free delivery '.self::join($rules, $company->free_delivery_match === 'all' ? 'and' : 'or');
    }

    /** The amount that makes a delivery free all by itself. */
    public static function freeOver(Company $company): ?float
    {
        $alone = $company->free_delivery_match !== 'all' || count(self::rules($company)) === 1;

        return $alone && $company->free_delivery_over !== null ? (float) $company->free_delivery_over : null;
    }

    /** Whether the cart's amount alone doesn't settle the fee: how far it goes, or how much goes to one address, counts too. */
    public static function dependsOnAddress(Company $company): bool
    {
        return array_diff_key(self::rules($company), ['over' => true]) !== [];
    }

    /**
     * Where deliveries start: set for them, or the company's own address.
     *
     * @return array{suburb: ?string, postcode: ?string}
     */
    public static function origin(Company $company): array
    {
        return $company->delivery_from_postcode
            ? ['suburb' => $company->delivery_from_suburb, 'postcode' => $company->delivery_from_postcode]
            : ['suburb' => $company->suburb, 'postcode' => $company->postcode];
    }

    /** @return array<string, string> */
    private static function rules(Company $company): array
    {
        $unit = $company->isWholesale() ? 'carton' : 'item';
        $from = self::origin($company)['suburb'];

        return array_filter([
            'km' => $company->free_delivery_km !== null ? "within {$company->free_delivery_km} km".($from ? ' of '.str($from)->title() : '') : null,
            'qty' => $company->free_delivery_min_qty !== null ? "with {$company->free_delivery_min_qty} or more ".str($unit)->plural() : null,
            'over' => $company->free_delivery_over !== null ? 'on orders over '.Money::format($company->free_delivery_over) : null,
        ]);
    }

    /** @param  array<string, string>  $parts */
    private static function join(array $parts, string $word): string
    {
        return collect($parts)->join(', ', count($parts) > 2 ? ", {$word} " : " {$word} ");
    }
}
