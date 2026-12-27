<?php

namespace App\Modules\Sales\Support;

use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Organization\Models\Company;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\PointEntry;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Points for bringing in customers. Bringing someone in earns nothing by itself: points come from what that person, and
 * the people they bring in, buy and pay for, each time they do. Joining is free and nobody has to buy anything to refer.
 */
final class Referrals
{
    public const MAX_LEVELS = 5;

    public static function enabled(Company $company): bool
    {
        return $company->referrals_on && Points::enabled($company) && max([0, ...self::rates($company)]) > 0;
    }

    /** @return list<float> points per $1, the direct referrer first */
    public static function rates(Company $company): array
    {
        return array_map(floatval(...), array_values($company->referral_levels ?? []));
    }

    /**
     * The people who get points when this customer pays an invoice raised today.
     *
     * @return list<array{id: int, level: int, rate: float}>|null
     */
    public static function shares(Company $company, ?int $customerId): ?array
    {
        if (! $customerId || ! self::enabled($company)) {
            return null;
        }
        $profile = CustomerProfile::query()->where('company_id', $company->id)->where('customer_id', $customerId)->first();
        $shares = [];
        foreach (self::rates($company) as $i => $rate) {
            $profile = $profile?->referred_by_id ? CustomerProfile::query()->find($profile->referred_by_id) : null;
            if (! $profile) {
                break;
            }
            // A blocked customer gets nothing, but keeps their place: nobody moves up a level.
            if ($rate > 0 && $profile->status !== 'blocked') {
                $shares[] = ['id' => $profile->id, 'level' => $i + 1, 'rate' => $rate];
            }
        }

        return $shares ?: null;
    }

    /**
     * Makes the ledger say what an invoice gave its referrers, for goods worth this much now. 0 until it is paid.
     */
    public static function settle(Invoice $invoice, float $goods): void
    {
        $there = CustomerProfile::query()->whereKey(array_column($invoice->referral_shares ?? [], 'id'))->pluck('id');
        foreach ($invoice->referral_shares ?? [] as $share) {
            if (! $there->contains($share['id'])) {
                continue;
            }
            $due = Points::forAmount($goods, (float) $share['rate']);
            $given = (int) PointEntry::query()->where('invoice_id', $invoice->id)->where('customer_profile_id', $share['id'])->sum('points');
            if ($due !== $given) {
                PointEntry::query()->create(['customer_profile_id' => $share['id'], 'sales_order_id' => $invoice->sales_order_id, 'invoice_id' => $invoice->id,
                    'kind' => $due > $given ? 'referral' : 'unreferral', 'level' => $share['level'], 'points' => $due - $given]);
            }
        }
    }

    /** Whose code a new customer filled in. Null when they left it empty or the shop has no referrals. */
    public static function referrer(Company $company, ?string $code, ?string $phone): ?CustomerProfile
    {
        if (! filled($code) || ! self::enabled($company)) {
            return null;
        }
        $referrer = CustomerProfile::query()->where('company_id', $company->id)->where('status', '!=', 'blocked')
            ->where('referral_code', mb_strtoupper(trim($code)))->with('customer')->first();
        if (! $referrer || $referrer->customer->isGuest()) {
            throw ValidationException::withMessages(['referral' => 'We don’t know this code. Check it, or leave it empty.']);
        }
        if ($phone && $referrer->customer->phone_digits === $referrer->customer::phoneDigits($phone)) {
            throw ValidationException::withMessages(['referral' => 'You can’t use your own code: that account has the same phone number.']);
        }

        return $referrer;
    }

    /** Puts a customer under someone, or under nobody. It counts for invoices raised from now on. */
    public static function place(CustomerProfile $profile, ?CustomerProfile $referrer): void
    {
        DB::transaction(function () use ($profile, $referrer) {
            // One change at a time per company, so two of them can't close a circle together.
            Company::query()->whereKey($profile->company_id)->lockForUpdate()->first();
            for ($up = $referrer, $seen = []; $up && ! isset($seen[$up->id]); $up = $up->referred_by_id ? CustomerProfile::query()->find($up->referred_by_id) : null) {
                if ($up->id === $profile->id) {
                    throw ValidationException::withMessages(['referrer' => $referrer->id === $profile->id ? 'Customers can’t refer themselves.' : 'This customer brought that person in, directly or through others.']);
                }
                $seen[$up->id] = true;
            }
            $profile->forceFill(['referred_by_id' => $referrer?->id, 'referred_at' => $referrer ? now() : null])->save();
        });
    }

    /**
     * People this customer brought in, directly and through others, and what their purchases gave.
     *
     * @return list<array{level: int, rate: float, people: int, points: int}>
     */
    public static function network(Company $company, CustomerProfile $profile): array
    {
        $earned = PointEntry::query()->where('customer_profile_id', $profile->id)->whereNotNull('level')->groupBy('level')->selectRaw('level, sum(points) as total')->pluck('total', 'level');
        $ids = collect([$profile->id]);
        $levels = [];
        foreach (array_pad(self::rates($company), (int) $earned->keys()->max(), 0.0) as $i => $rate) {
            $ids = $ids->isEmpty() ? $ids : CustomerProfile::query()->whereIn('referred_by_id', $ids)->pluck('id');
            $levels[] = ['level' => $i + 1, 'rate' => $rate, 'people' => $ids->count(), 'points' => (int) ($earned[$i + 1] ?? 0)];
        }

        return $levels;
    }

    /**
     * Everyone under this customer as far down as the shop gives points, level by level, newest first. Each has a
     * "level"; referred_by_id says whose branch they are on, and that person is always in the list.
     *
     * @return Collection<int, CustomerProfile>
     */
    public static function branches(Company $company, CustomerProfile $profile, int $limit): Collection
    {
        $all = collect();
        $above = [$profile->id];
        foreach (self::rates($company) as $i => $rate) {
            if (! $above || $all->count() >= $limit) {
                break;
            }
            $people = CustomerProfile::query()->whereIn('referred_by_id', $above)->with('customer')->withExists(['paidInvoices as bought'])
                ->latest('referred_at')->latest('id')->limit($limit - $all->count())->get()->each(fn (CustomerProfile $p) => $p->setAttribute('level', $i + 1));
            $all = $all->concat($people);
            $above = $people->modelKeys();
        }

        return $all;
    }

    /** @return Collection<int, CustomerProfile> the people they brought in themselves, newest first */
    public static function friends(CustomerProfile $profile, int $limit): Collection
    {
        return CustomerProfile::query()->where('referred_by_id', $profile->id)->with('customer')
            ->withExists(['paidInvoices as bought'])->latest('referred_at')->latest('id')->limit($limit)->get();
    }
}
