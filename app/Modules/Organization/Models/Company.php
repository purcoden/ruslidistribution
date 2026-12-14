<?php

namespace App\Modules\Organization\Models;

use App\Models\User;
use App\Support\CompanyContext;
use App\Support\Enums\Role;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A company under the parent company (config/group.php). User roles and permissions apply per company.
 */
#[Fillable(['code', 'name', 'legal_name', 'logo_path', 'active'])]
class Company extends Model
{
    protected function casts(): array
    {
        return [
            'active' => 'boolean',
        ];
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
