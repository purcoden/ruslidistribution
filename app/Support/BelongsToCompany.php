<?php

namespace App\Support;

use App\Modules\Organization\Models\Company;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * For records that belong to one company (products, suppliers, …).
 */
trait BelongsToCompany
{
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function scopeForCurrentCompany(Builder $query): void
    {
        $query->where($this->qualifyColumn('company_id'), app(CompanyContext::class)->id());
    }

    /**
     * A record of another company is "not found", so its existence isn't revealed.
     */
    public function abortUnlessInCurrentCompany(): static
    {
        abort_unless((int) $this->company_id === app(CompanyContext::class)->id(), 404);

        return $this;
    }
}
