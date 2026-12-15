<?php

namespace App\Modules\Organization\Models;

use App\Models\User;
use App\Support\CompanyContext;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One user's membership of one company. Roles live in the permission package's
 * tables, with the company as the team context.
 *
 * This table deliberately has no global scope: users need to read all their
 * memberships to pick a company.
 */
#[Fillable(['company_id', 'user_id', 'active'])]
class CompanyUser extends Model
{
    protected $table = 'company_users';

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
        ];
    }

    /**
     * Memberships of the current company only. The table has no global scope, so user list
     * queries must use this scope to keep other companies' users out.
     *
     * @param  Builder<self>  $query
     */
    public function scopeForActiveCompany($query): void
    {
        $query->where('company_id', app(CompanyContext::class)->id());
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
