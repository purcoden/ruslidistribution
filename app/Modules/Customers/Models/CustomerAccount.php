<?php

namespace App\Modules\Customers\Models;

use App\Modules\Organization\Models\Company;
use App\Modules\Store\Notifications\StorePasswordReset;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * A trade customer's login for the web store. It sees only its own customer's orders and invoices.
 */
#[Fillable(['company_id', 'customer_id', 'name', 'email', 'city', 'password', 'status'])]
#[Hidden(['password', 'remember_token'])]
class CustomerAccount extends Authenticatable
{
    use Notifiable;

    public const STATUSES = ['pending' => 'Awaiting approval', 'active' => 'Active', 'disabled' => 'Disabled'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'decided_at' => 'datetime', 'last_login_at' => 'datetime', 'news_consent_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new StorePasswordReset($token));
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(CustomerFavorite::class);
    }

    /**
     * Agreeing to (or stopping) news by email. When and where it was given is kept, as Australian spam rules ask for proof.
     */
    public function setNews(bool $wanted, string $source): void
    {
        if ($wanted !== ($this->news_consent_at !== null)) {
            $this->forceFill(['news_consent_at' => $wanted ? now() : null, 'news_consent_source' => $source])->save();
        }
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function statusTone(): string
    {
        return match ($this->status) {
            'active' => 'success',
            'disabled' => 'danger',
            default => 'warning',
        };
    }
}
