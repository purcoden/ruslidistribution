<?php

namespace App\Modules\Customers\Models;

use App\Modules\Organization\Models\Company;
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
        return ['credit_limit' => 'decimal:2', 'level_locked' => 'boolean'];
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
