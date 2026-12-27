<?php

namespace App\Modules\Customers\Models;

use App\Support\Abn;
use App\Support\CompanyContext;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One customer for the whole group (one online account later). Each company keeps its own
 * profile (code, status, notes) and delivery addresses; staff only see customers with a profile in their company.
 */
#[Fillable(['type', 'name', 'contact_name', 'abn', 'email', 'phone'])]
class Customer extends Model
{
    public const TYPES = ['individual' => 'Individual', 'business' => 'Business'];

    protected static function booted(): void
    {
        static::saving(function (self $customer): void {
            $customer->phone_digits = self::phoneDigits($customer->phone);
            // An email of their own makes them a regular customer.
            if ($customer->email) {
                $customer->guest_email = null;
            }
        });
    }

    /** Ordered without an account; see GuestCustomer. */
    public function isGuest(): bool
    {
        return $this->guest_email !== null;
    }

    /** Where to write to them: a guest's email is kept apart, as it was never checked. */
    public function contactEmail(): ?string
    {
        return $this->email ?: $this->guest_email;
    }

    /** Web store logins, one per company at most. */
    public function webAccounts(): HasMany
    {
        return $this->hasMany(CustomerAccount::class);
    }

    public function profiles(): HasMany
    {
        return $this->hasMany(CustomerProfile::class);
    }

    /**
     * Profile in the current company.
     */
    public function profile(): HasOne
    {
        return $this->hasOne(CustomerProfile::class)->where('company_id', app(CompanyContext::class)->id());
    }

    /**
     * Addresses in the current company.
     */
    public function addresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class)->where('company_id', app(CompanyContext::class)->id())
            ->orderByDesc('is_default')->orderBy('id');
    }

    public function scopeInCurrentCompany(Builder $query): void
    {
        $query->whereHas('profiles', fn (Builder $q) => $q->where('company_id', app(CompanyContext::class)->id()));
    }

    public function formattedAbn(): ?string
    {
        return $this->abn ? Abn::format($this->abn) : null;
    }

    /**
     * Australian numbers compared without spaces or the +61 prefix: "+61 412 345 678" = "0412 345 678".
     */
    public static function phoneDigits(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone) ?? '';

        if (str_starts_with($digits, '61') && strlen($digits) === 11) {
            $digits = '0'.substr($digits, 2);
        }

        return $digits === '' ? null : $digits;
    }
}
