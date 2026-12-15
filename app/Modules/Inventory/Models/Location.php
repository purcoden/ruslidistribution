<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Organization\Models\Company;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A place that holds stock. Shared by the group; each location lists the companies that keep stock there.
 */
#[Fillable(['code', 'name', 'type', 'address', 'active'])]
class Location extends Model
{
    public const TYPES = ['warehouse' => 'Warehouse', 'store' => 'Store', 'showroom' => 'Showroom'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class);
    }

    public function bins(): HasMany
    {
        return $this->hasMany(Bin::class)->orderBy('code');
    }

    public function scopeForCompany(Builder $query, int $companyId): void
    {
        $query->where('active', true)->whereHas('companies', fn (Builder $q) => $q->whereKey($companyId))->orderBy('name');
    }

    public function servesCompany(int $companyId): bool
    {
        return $this->active && $this->companies()->whereKey($companyId)->exists();
    }

    /**
     * @return array<int, string> id => name, active locations of the company
     */
    public static function options(int $companyId): array
    {
        return self::query()->forCompany($companyId)->pluck('name', 'id')->all();
    }
}
