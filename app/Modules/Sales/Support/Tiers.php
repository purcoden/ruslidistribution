<?php

namespace App\Modules\Sales\Support;

use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Activity\Support\Notifier;
use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Organization\Models\Company;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\PriceLevel;
use App\Support\Enums\ActivityEvent;
use App\Support\Money;
use Illuminate\Support\Collection;

/**
 * Price levels as ANA Food's customer tiers, lowest first. New customers get the starting level. A level with a "reach at" is given by
 * itself once a customer has that many paid orders, or has paid that much. Customers only ever move up by themselves; staff can
 * put them on any level and lock it.
 */
final class Tiers
{
    public const BY = ['orders' => 'Number of paid orders', 'spend' => 'Amount paid, including GST ($)'];

    /** Retail shops have public prices, so tiers are for trade customers only. */
    public static function enabled(Company $company): bool
    {
        return $company->isWholesale();
    }

    /** The level a new customer gets, if any. */
    public static function startingId(Company $company): ?int
    {
        return self::enabled($company) && $company->starting_level_id
            ? PriceLevel::query()->whereKey($company->starting_level_id)->where('active', true)->value('id')
            : null;
    }

    /**
     * What customers have bought and paid for: customer id => orders or dollars. Bills credited in full don't count.
     *
     * @return Collection<int, float>
     */
    public static function reached(Company $company, ?int $customerId = null): Collection
    {
        // A sale without an order would count by its own number.
        $sum = $company->level_up_by === 'spend' ? 'sum(total - amount_credited)' : 'count(distinct coalesce(sales_order_id, -id))';

        return Invoice::query()->where('company_id', $company->id)->where('type', 'invoice')->whereNotNull('customer_id')
            ->when($customerId, fn ($query) => $query->where('customer_id', $customerId))
            ->whereRaw('total - amount_paid - amount_credited <= 0.004')->whereRaw('total - amount_credited > 0.004')
            ->groupBy('customer_id')->selectRaw("customer_id, {$sum} as reached")->toBase()->pluck('reached', 'customer_id')->map(fn ($v) => (float) $v);
    }

    /** Moves a customer up when what they have paid for reaches a higher level. Call after money comes in. */
    public static function review(Company $company, ?int $customerId): void
    {
        if (! $customerId || ! self::enabled($company)) {
            return;
        }
        $levels = self::levels($company);
        $profile = CustomerProfile::query()->where('company_id', $company->id)->where('customer_id', $customerId)->where('level_locked', false)->first();
        if (! $profile || $levels->whereNotNull('reach_at')->isEmpty()) {
            return;
        }
        $level = self::target($levels, $profile, self::reached($company, $customerId)[$customerId] ?? 0.0);
        if ($level) {
            self::move($company, $profile, $level);
            app(Notifier::class)->withPermission($company->id, 'pricing.update', 'Customer moved up a tier', "{$profile->customer->name} is now on {$level->name}.", 'user', route('customers.show', $profile->customer_id));
        }
    }

    /**
     * Customers who could be on a higher level today: those who already reached one, and those without a level when there is a starting one.
     *
     * @return Collection<int, array{profile: CustomerProfile, level: PriceLevel}>
     */
    public static function waiting(Company $company): Collection
    {
        $levels = self::levels($company);
        $reached = self::reached($company);
        $start = $levels->firstWhere('id', $company->starting_level_id);

        return CustomerProfile::query()->where('company_id', $company->id)->where('level_locked', false)->with('customer:id,name')->get()
            ->map(function (CustomerProfile $profile) use ($levels, $reached, $start) {
                $level = self::target($levels, $profile, $reached[$profile->customer_id] ?? 0.0);
                // Never below the starting level.
                if (! $profile->price_level_id && $start && (! $level || self::rank($levels, $level->id) < self::rank($levels, $start->id))) {
                    $level = $start;
                }

                return $level ? ['profile' => $profile, 'level' => $level] : null;
            })->filter()->values();
    }

    public static function move(Company $company, CustomerProfile $profile, PriceLevel $level): void
    {
        $before = $profile->price_level_id;
        $from = $profile->price_level_id ? PriceLevel::query()->whereKey($profile->price_level_id)->value('name') : 'base prices';
        $profile->forceFill(['price_level_id' => $level->id])->save();
        app(ActivityLogger::class)->log(ActivityEvent::CustomerPricingUpdated, "Moved {$profile->customer->name} ({$profile->code}) up from {$from} to {$level->name}.", [], null, null, $profile->company_id);
        self::announce($company, $profile, $before);
    }

    /**
     * Emails a customer whose level just changed, when it is a higher one. Coming from no level, the starting one is nothing to announce:
     * every new customer has it.
     */
    public static function announce(Company $company, CustomerProfile $profile, ?int $before): void
    {
        if (! self::enabled($company) || ! $profile->price_level_id) {
            return;
        }
        $levels = self::levels($company);
        $level = $levels->firstWhere('id', $profile->price_level_id);
        $from = $before ? self::rank($levels, $before) : self::rank($levels, $company->starting_level_id);
        if ($level?->active && self::rank($levels, $level->id) > $from) {
            CustomerMail::movedUp($company, $profile, $level);
        }
    }

    /**
     * How far a customer is from the next level they get by themselves, or null when there is none.
     *
     * @return array{level: string, by: string, have: float, need: float, percent: float}|null
     */
    public static function next(Company $company, CustomerProfile $profile): ?array
    {
        if (! self::enabled($company) || $profile->level_locked) {
            return null;
        }
        $levels = self::levels($company);
        $rank = self::rank($levels, $profile->price_level_id);
        $next = $levels->first(fn (PriceLevel $l, int $i) => $i > $rank && $l->active && $l->reach_at !== null);

        return $next ? [
            'level' => $next->name, 'by' => $company->level_up_by, 'have' => self::reached($company, $profile->customer_id)[$profile->customer_id] ?? 0.0,
            'need' => (float) $next->reach_at, 'percent' => (float) $next->discount_percent,
        ] : null;
    }

    /** "10 paid orders" or "$5,000.00 paid". */
    public static function amount(Company $company, float $value): string
    {
        return $company->level_up_by === 'spend' ? Money::format($value).' paid' : (int) $value.' paid '.str('order')->plural((int) $value);
    }

    /** @return Collection<int, PriceLevel> lowest first */
    public static function levels(Company $company): Collection
    {
        return PriceLevel::query()->where('company_id', $company->id)->orderBy('sort')->orderBy('id')->get();
    }

    /**
     * The highest level this much reaches, when that is above the customer's own.
     *
     * @param  Collection<int, PriceLevel>  $levels
     */
    private static function target(Collection $levels, CustomerProfile $profile, float $reached): ?PriceLevel
    {
        $rank = self::rank($levels, $profile->price_level_id);

        return $levels->last(fn (PriceLevel $l, int $i) => $i > $rank && $l->active && $l->reach_at !== null && $reached + 0.004 >= (float) $l->reach_at);
    }

    /** @param  Collection<int, PriceLevel>  $levels */
    private static function rank(Collection $levels, ?int $levelId): int
    {
        $rank = $levelId ? $levels->search(fn (PriceLevel $l) => $l->id === $levelId) : false;

        return $rank === false ? -1 : $rank;
    }
}
