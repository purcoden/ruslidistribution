<?php

namespace App\Modules\Customers\Models;

use App\Modules\Organization\Models\Company;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\PaymentTerm;
use App\Modules\Sales\Models\PointEntry;
use App\Modules\Sales\Models\PriceLevel;
use App\Support\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['company_id', 'code', 'status', 'notes', 'price_level_id', 'level_locked', 'payment_term_id', 'credit_limit', 'credit_policy'])]
class CustomerProfile extends Model
{
    use BelongsToCompany;

    /** On hold: orders need approval. Blocked: no new orders. */
    public const STATUSES = ['active' => 'Active', 'hold' => 'On hold', 'blocked' => 'Blocked'];

    protected function casts(): array
    {
        return ['credit_limit' => 'decimal:2', 'level_locked' => 'boolean', 'referred_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $profile) => $profile->referral_code ??= self::newReferralCode());
    }

    /** Seven characters without look-alikes (0/O, 1/I/L), as people read codes out to each other. */
    private static function newReferralCode(): string
    {
        do {
            $code = implode('', array_map(fn () => 'ABCDEFGHJKMNPQRSTUVWXYZ23456789'[random_int(0, 30)], range(1, 7)));
        } while (self::query()->where('referral_code', $code)->exists());

        return $code;
    }

    public function statusTone(): string
    {
        return match ($this->status) {
            'hold' => 'warning',
            'blocked' => 'danger',
            default => 'success',
        };
    }

    /**
     * The customer's own over-limit rule, or the company's.
     */
    public static function creditPolicyLabel(self $profile, Company $company): string
    {
        return $profile->credit_policy
            ? Company::CREDIT_POLICIES[$profile->credit_policy]
            : (Company::CREDIT_POLICIES[$company->credit_policy] ?? '—').' (default)';
    }

    public function priceLevel(): BelongsTo
    {
        return $this->belongsTo(PriceLevel::class);
    }

    public function paymentTerm(): BelongsTo
    {
        return $this->belongsTo(PaymentTerm::class);
    }

    public function pointEntries(): HasMany
    {
        return $this->hasMany(PointEntry::class)->latest('id');
    }

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(self::class, 'referred_by_id');
    }

    /** People they brought in themselves. */
    public function referrals(): HasMany
    {
        return $this->hasMany(self::class, 'referred_by_id');
    }

    /** For whereHas and withExists only: it compares with the outer query. */
    public function paidInvoices(): HasMany
    {
        return $this->hasMany(Invoice::class, 'customer_id', 'customer_id')->whereColumn('invoices.company_id', 'customer_profiles.company_id')
            ->where('type', 'invoice')->where('total', '>', 0)->whereRaw('amount_paid + amount_credited >= total');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Next free code such as "C00012".
     */
    public static function nextCode(int $companyId): string
    {
        $numbers = self::query()->where('company_id', $companyId)->where('code', 'like', 'C%')->pluck('code')
            ->map(fn (string $code) => ctype_digit(substr($code, 1)) ? (int) substr($code, 1) : 0);

        return 'C'.str_pad((string) ($numbers->max() + 1), 5, '0', STR_PAD_LEFT);
    }
}
