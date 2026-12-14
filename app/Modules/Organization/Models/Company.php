<?php

namespace App\Modules\Organization\Models;

use App\Models\User;
use App\Modules\Audit\Concerns\Auditable;
use App\Support\CompanyContext;
use App\Support\Enums\Role;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Perusahaan di bawah Bina Group (BGT, BNX, TTL). Pemilik data, kop surat, dan nomor dokumen.
 */
#[Fillable(['code', 'name', 'legal_name', 'logo_path', 'quote_prefix', 'min_margin_pct', 'active'])]
class Company extends Model
{
    use Auditable;

    protected function casts(): array
    {
        return [
            'min_margin_pct' => 'decimal:2',
            'active' => 'boolean',
        ];
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class)->withoutGlobalScopes();
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(CompanyUser::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'company_users')->withPivot(['branch_id', 'active']);
    }

    /**
     * Tambah atau perbarui anggota perusahaan beserta role-nya di perusahaan ini.
     */
    public function addMember(User $user, Role|string $role, ?Branch $branch = null): CompanyUser
    {
        $membership = CompanyUser::query()->updateOrCreate(
            ['company_id' => $this->getKey(), 'user_id' => $user->getKey()],
            ['branch_id' => $branch?->getKey(), 'active' => true],
        );

        app(CompanyContext::class)->using($this, fn () => $user->syncRoles([$role instanceof Role ? $role->value : $role]));

        return $membership;
    }

    protected function auditCompanyId(): ?int
    {
        return (int) $this->getKey();
    }
}
