<?php

namespace App\Modules\Organization\Models;

use App\Models\User;
use App\Modules\Sales\Models\PaymentTerm;
use App\Modules\Sales\Models\PriceLevel;
use App\Modules\Settings\Models\TaxCode;
use App\Support\Abn;
use App\Support\CompanyContext;
use App\Support\Enums\Role;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A company under the parent company (config/group.php). User roles and permissions apply per company.
 */
#[Fillable([
    'code', 'name', 'legal_name', 'logo_path', 'active',
    'abn', 'phone', 'email', 'address_line', 'suburb', 'state', 'postcode', 'gst_registered', 'prices_include_gst', 'track_expiry_default',
    'delivery_fee', 'free_delivery_over', 'free_delivery_km', 'free_delivery_min_qty', 'free_delivery_match', 'delivery_from_suburb', 'delivery_from_postcode', 'pos_max_discount',
    'points_signup', 'points_earn', 'points_per_dollar', 'points_min_redeem', 'points_max_percent', 'email_settings',
])]
class Company extends Model
{
    /** Refund rules a new company starts with; see Refunds. */
    protected $attributes = [
        'refunds_on' => true, 'refund_days' => 14, 'refund_photo' => true,
        'refund_conditions' => "Unused, unopened and in the original packaging\nSent back with the invoice or order number\nYou pay the cost of sending it back",
    ];

    /** What happens when an order goes over a customer's credit limit or the customer has overdue invoices. */
    public const CREDIT_POLICIES = ['warn' => 'Warn only', 'approve' => 'Needs approval', 'block' => 'Not allowed'];

    protected static function booted(): void
    {
        static::created(function (self $company): void {
            $company->taxCodes()->createMany(TaxCode::DEFAULTS);
            PriceLevel::createDefaults($company->id);
            PaymentTerm::createDefaults($company->id);
            if ($company->isWholesale()) {
                $company->forceFill(['starting_level_id' => PriceLevel::query()->where('company_id', $company->id)->orderBy('sort')->orderBy('id')->value('id')])->saveQuietly();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'gst_registered' => 'boolean',
            'prices_include_gst' => 'boolean',
            'track_expiry_default' => 'boolean',
            'adjustment_approval_limit' => 'decimal:2',
            'delivery_fee' => 'decimal:2',
            'free_delivery_over' => 'decimal:2',
            'pos_max_discount' => 'decimal:2',
            'po_approval_limit' => 'decimal:2',
            'web_payment_methods' => 'array',
            'free_delivery_km' => 'integer',
            'free_delivery_min_qty' => 'integer',
            'points_signup' => 'integer',
            'points_earn' => 'decimal:2',
            'email_settings' => 'array',
            'points_per_dollar' => 'integer',
            'points_min_redeem' => 'integer',
            'points_max_percent' => 'integer',
            'referrals_on' => 'boolean',
            'referral_levels' => 'array',
            'refunds_on' => 'boolean',
            'refund_days' => 'integer',
            'refund_photo' => 'boolean',
        ];
    }

    /** ANA Food sells to businesses by the carton; the other shops sell single items to the public. */
    public function isWholesale(): bool
    {
        return $this->code === config('store.company');
    }

    public function taxCodes(): HasMany
    {
        return $this->hasMany(TaxCode::class);
    }

    public function formattedAbn(): ?string
    {
        return $this->abn ? Abn::format($this->abn) : null;
    }

    /**
     * Address as printed on documents: street, then "Suburb STATE 2000".
     *
     * @return list<string>
     */
    public function addressLines(): array
    {
        $locality = trim(implode(' ', array_filter([$this->suburb, $this->state, $this->postcode])));

        return array_values(array_filter([$this->address_line, $locality]));
    }

    /**
     * Where customers send their money, label => value. Empty until staff fill it in (Settings → Payment terms).
     *
     * @return array<string, string>
     */
    public function bankDetails(): array
    {
        return array_filter([
            'Account name' => $this->bank_account_name, 'BSB' => $this->bank_bsb, 'Account number' => $this->bank_account_number, 'PayID' => $this->payid,
        ]);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(CompanyUser::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'company_users')->withPivot('active');
    }

    /**
     * Add or reactivate a member of this company, with their role here.
     */
    public function addMember(User $user, Role|string $role): CompanyUser
    {
        $membership = CompanyUser::query()->updateOrCreate(
            ['company_id' => $this->getKey(), 'user_id' => $user->getKey()],
            ['active' => true],
        );

        app(CompanyContext::class)->using($this, fn () => $user->syncRoles([$role instanceof Role ? $role->value : $role]));

        return $membership;
    }
}
