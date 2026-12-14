<?php

namespace App\Modules\Organization\Models;

use App\Models\User;
use App\Modules\Audit\Concerns\Auditable;
use App\Support\CompanyContext;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Keanggotaan satu pengguna di satu perusahaan. Role disimpan di tabel role milik
 * paket permission, dengan perusahaan sebagai konteks tim.
 *
 * Tabel ini sengaja tidak memakai BelongsToCompany: pengguna perlu membaca semua
 * keanggotaannya untuk memilih perusahaan.
 */
#[Fillable(['company_id', 'user_id', 'branch_id', 'active'])]
class CompanyUser extends Model
{
    use Auditable;

    protected $table = 'company_users';

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
        ];
    }

    /**
     * Keanggotaan di perusahaan aktif saja. Tabel ini sengaja tanpa global scope, jadi kueri daftar
     * pengguna harus memakai scope ini agar nama pengguna perusahaan lain tidak ikut.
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

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withoutGlobalScopes();
    }
}
