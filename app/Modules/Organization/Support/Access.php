<?php

namespace App\Modules\Organization\Support;

use App\Models\User;
use App\Modules\Organization\Models\CompanyUser;
use App\Support\CompanyContext;
use App\Support\RoleCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Cakupan data menurut role di perusahaan aktif:
 * Admin Group dan Direksi melihat semua; Manager dan Supervisor melihat seluruh perusahaan
 * tetapi hanya mengubah cabangnya; Sales hanya data miliknya.
 */
final class Access
{
    /** Filter cabang tambahan dari header dashboard; hanya berlaku untuk tabel yang punya kolom branch_id. */
    private ?int $branchFilter = null;

    public function __construct(private readonly CompanyContext $context) {}

    public function filterBranch(?int $branchId): void
    {
        $this->branchFilter = $branchId;
    }

    public function levelFor(User $user): AccessLevel
    {
        $rank = fn (AccessLevel $l) => match ($l) {
            AccessLevel::All => 2, AccessLevel::Branch => 1, AccessLevel::Own => 0
        };
        $best = AccessLevel::Own;

        foreach ($user->getRoleNames() as $name) {
            $level = RoleCatalog::levelOf($name);

            if ($rank($level) > $rank($best)) {
                $best = $level;
            }
        }

        return $best;
    }

    public function membership(User $user): ?CompanyUser
    {
        $companyId = $this->context->id();

        return $companyId === null ? null : $user->membershipFor($companyId);
    }

    /**
     * Batasi kueri ke baris yang boleh dilihat pengguna.
     *
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    public function scopeVisible(Builder $query, User $user, string $ownerColumn = 'owner_id'): Builder
    {
        if ($this->levelFor($user) === AccessLevel::Own) {
            $query->where($query->getModel()->qualifyColumn($ownerColumn), $user->getKey());
        }

        if ($this->branchFilter !== null) {
            $table = $query->getModel()->getTable();

            if (Schema::hasColumn($table, 'branch_id')) {
                $query->where($query->getModel()->qualifyColumn('branch_id'), $this->branchFilter);
            }
        }

        return $query;
    }

    /**
     * Apakah pengguna boleh mengubah baris ini (di luar izin modul).
     */
    public function canModify(User $user, Model $record, string $ownerColumn = 'owner_id'): bool
    {
        return match ($this->levelFor($user)) {
            AccessLevel::All => true,
            AccessLevel::Own => (int) $record->getAttribute($ownerColumn) === (int) $user->getKey(),
            AccessLevel::Branch => $this->inUsersBranch($user, $record),
        };
    }

    private function inUsersBranch(User $user, Model $record): bool
    {
        $branchId = $this->membership($user)?->branch_id;

        // Anggota tanpa cabang tertentu mengelola semua cabang.
        if ($branchId === null) {
            return true;
        }

        return (int) $record->getAttribute('branch_id') === (int) $branchId;
    }
}
