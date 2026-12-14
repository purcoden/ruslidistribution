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
 * Perusahaan di bawah perusahaan induk (config/group.php). Role dan izin pengguna berlaku per perusahaan.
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
     * Tambah atau aktifkan kembali anggota perusahaan beserta role-nya di perusahaan ini.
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
