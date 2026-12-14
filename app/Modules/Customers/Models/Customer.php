<?php

namespace App\Modules\Customers\Models;

use App\Models\User;
use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Support\Access;
use App\Modules\Pipeline\Models\Opportunity;
use App\Modules\Tasks\Models\Interaction;
use App\Modules\Tasks\Models\Task;
use App\Support\Concerns\BelongsToCompany;
use App\Support\Enums\CustomerStatus;
use App\Support\Enums\EntityType;
use App\Support\Enums\Tier;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

#[Fillable([
    'branch_id', 'owner_id', 'entity_type', 'name', 'npwp', 'industry', 'tier', 'city', 'address', 'lat', 'lng',
    'transport_modes', 'main_ports', 'commodities', 'status', 'contract_ends_on', 'last_order_on',
])]
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use Auditable, BelongsToCompany, HasFactory, SoftDeletes;

    protected $attributes = [
        'entity_type' => 'company',
        'status' => 'prospect',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $customer): void {
            $customer->name_key = self::makeNameKey($customer->name);
            $customer->npwp = self::normalizeNpwp($customer->npwp);
        });
    }

    protected static function newFactory(): CustomerFactory
    {
        return CustomerFactory::new();
    }

    protected function casts(): array
    {
        return [
            'entity_type' => EntityType::class,
            'tier' => Tier::class,
            'status' => CustomerStatus::class,
            'lat' => 'decimal:7',
            'lng' => 'decimal:7',
            'transport_modes' => 'array',
            'main_ports' => 'array',
            'commodities' => 'array',
            'contract_ends_on' => 'date',
            'last_order_on' => 'date',
        ];
    }

    /**
     * Kunci perbandingan nama: huruf kecil, tanpa bentuk badan usaha dan tanda baca,
     * sehingga "PT. Samudra Niaga" dan "Samudra Niaga, PT" dianggap sama.
     */
    public static function makeNameKey(?string $name): string
    {
        $key = Str::of((string) $name)->lower()->ascii()
            ->replaceMatches('/\b(pt|cv|ud|pd|tbk|persero)\b/', ' ')
            ->replaceMatches('/[^a-z0-9]+/', '')
            ->toString();

        return $key === '' ? Str::lower((string) $name) : $key;
    }

    public static function normalizeNpwp(?string $npwp): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $npwp);

        return $digits === '' || $digits === null ? null : $digits;
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withoutGlobalScopes();
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    public function primaryContact(): HasOne
    {
        return $this->hasOne(Contact::class)->where('is_primary', true);
    }

    public function opportunities(): HasMany
    {
        return $this->hasMany(Opportunity::class);
    }

    public function interactions(): HasMany
    {
        return $this->hasMany(Interaction::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        app(Access::class)->scopeVisible($query, $user);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        $term = trim((string) $term);

        if ($term === '') {
            return;
        }

        $like = '%'.addcslashes($term, '%_\\').'%';
        $digits = Customer::normalizeNpwp($term);

        $query->where(function (Builder $q) use ($like, $digits): void {
            $q->where('name', 'like', $like)
                ->orWhere('city', 'like', $like)
                ->orWhere('industry', 'like', $like)
                ->orWhereHas('contacts', fn (Builder $c) => $c->where('name', 'like', $like)->orWhere('email', 'like', $like));

            if ($digits !== null && strlen($digits) >= 5) {
                $q->orWhere('npwp', 'like', "%{$digits}%");
            }
        });
    }
}
