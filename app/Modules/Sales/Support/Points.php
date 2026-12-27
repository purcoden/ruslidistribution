<?php

namespace App\Modules\Sales\Support;

use App\Models\User;
use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Organization\Models\Company;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\InvoiceLine;
use App\Modules\Sales\Models\PointEntry;
use App\Modules\Sales\Models\SalesOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Customer points: given when someone registers and for what they buy, taken off the price of a web order's goods. They are a discount, so
 * GST is worked out on what is left, and they never turn into money.
 */
final class Points
{
    /** Off until the company says how many points make a dollar. */
    public static function enabled(Company $company): bool
    {
        return (int) $company->points_per_dollar > 0;
    }

    public static function balance(CustomerProfile $profile): int
    {
        return (int) PointEntry::query()->where('customer_profile_id', $profile->id)->sum('points');
    }

    public static function worth(Company $company, int $points): float
    {
        return self::enabled($company) ? floor($points * 100 / $company->points_per_dollar) / 100 : 0.0;
    }

    /**
     * The most points an order may use: what the customer has, up to the company's share of the goods.
     */
    public static function usable(Company $company, int $balance, float $goods): int
    {
        if (! self::enabled($company)) {
            return 0;
        }
        $most = min($balance, (int) floor(round($goods * $company->points_max_percent / 100 * $company->points_per_dollar, 4)));

        return $most >= max(1, (int) $company->points_min_redeem) ? $most : 0;
    }

    public static function welcome(Company $company, CustomerProfile $profile): int
    {
        $points = self::enabled($company) ? (int) $company->points_signup : 0;
        if ($points > 0) {
            self::add($profile, 'signup', $points);
        }

        return $points;
    }

    /**
     * Makes the ledger say that an order uses this many points: takes more, or gives some back.
     */
    public static function settle(SalesOrder $order, CustomerProfile $profile, int $points): void
    {
        $taken = -(int) PointEntry::query()->where('customer_profile_id', $profile->id)->where('sales_order_id', $order->id)->whereNull('invoice_id')->sum('points');
        if ($points !== $taken) {
            self::add($profile, $points > $taken ? 'redeemed' : 'returned', $taken - $points, $order);
        }
    }

    /** Points an amount of goods is worth at the company's rate today. */
    public static function earned(Company $company, float $goods): int
    {
        return self::enabled($company) ? self::forAmount($goods, (float) $company->points_earn) : 0;
    }

    public static function forAmount(float $goods, float $rate): int
    {
        return (int) floor(round(max(0, $goods) * $rate, 4));
    }

    /**
     * Makes the ledger say what an invoice earned the buyer and whoever referred them: nothing until it is paid in full,
     * less when goods are credited. Call after every payment and credit note. Goods count at what was paid for them; the
     * delivery fee doesn't.
     */
    public static function settleEarned(Invoice $invoice): void
    {
        $rate = (float) $invoice->points_earn;
        if (($rate <= 0 && ! $invoice->referral_shares) || ! $invoice->customer_id || $invoice->isCreditNote()) {
            return;
        }

        $column = Company::query()->whereKey($invoice->company_id)->value('prices_include_gst') ? 'total' : 'net';
        $goods = (float) $invoice->lines()->whereNotNull('variant_id')->sum($column)
            - (float) InvoiceLine::query()->whereNotNull('variant_id')->whereIn('invoice_id', $invoice->creditNotes()->select('id'))->sum($column);
        $goods = $invoice->balance() <= 0.004 ? $goods : 0.0;
        Referrals::settle($invoice, $goods);

        // A guest has no account to use points from.
        $profile = $rate > 0 ? CustomerProfile::query()->where('company_id', $invoice->company_id)->where('customer_id', $invoice->customer_id)
            ->whereHas('customer', fn ($q) => $q->whereNull('guest_email'))->first() : null;
        if (! $profile) {
            return;
        }
        $due = self::forAmount($goods, $rate);
        $given = (int) PointEntry::query()->where('invoice_id', $invoice->id)->where('customer_profile_id', $profile->id)->sum('points');
        if ($due !== $given) {
            PointEntry::query()->create(['customer_profile_id' => $profile->id, 'sales_order_id' => $invoice->sales_order_id, 'invoice_id' => $invoice->id,
                'kind' => $due > $given ? 'earned' : 'unearned', 'points' => $due - $given]);
        }
    }

    /** Staff give or take points by hand. */
    public static function adjust(CustomerProfile $profile, int $points, string $note, User $user): void
    {
        DB::transaction(function () use ($profile, $points, $note, $user) {
            self::lock($profile);
            if (self::balance($profile) + $points < 0) {
                throw ValidationException::withMessages(['points' => 'The customer doesn’t have that many points.']);
            }
            self::add($profile, 'adjusted', $points, null, $note, $user);
        });
    }

    /** Two orders at once can't spend the same points. */
    public static function lock(CustomerProfile $profile): void
    {
        CustomerProfile::query()->whereKey($profile->id)->lockForUpdate()->first();
    }

    /**
     * Spreads a discount over amounts in proportion, to the cent.
     *
     * @param  list<float>  $amounts
     * @return list<float>
     */
    public static function spread(float $discount, array $amounts): array
    {
        $total = array_sum($amounts);
        $before = 0.0;

        return array_map(function (float $amount) use ($discount, $total, &$before) {
            $share = self::share($discount, $before, $before + $amount, $total);
            $before += $amount;

            return $share;
        }, $amounts);
    }

    /** The part of a discount that belongs to units $from–$to of $total. Parts always add up to the whole. */
    public static function share(float $discount, float $from, float $to, float $total): float
    {
        if ($discount <= 0 || $total <= 0) {
            return 0.0;
        }
        $upTo = fn (float $units) => round($discount * min(1, $units / $total), 2);

        return round($upTo($to) - $upTo($from), 2);
    }

    private static function add(CustomerProfile $profile, string $kind, int $points, ?SalesOrder $order = null, ?string $note = null, ?User $user = null): void
    {
        PointEntry::query()->create(['customer_profile_id' => $profile->id, 'sales_order_id' => $order?->id, 'kind' => $kind, 'points' => $points, 'note' => $note, 'created_by' => $user?->id]);
    }
}
