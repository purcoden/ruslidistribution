<?php

namespace App\Modules\Tickets\Support;

use App\Models\User;
use App\Modules\Organization\Models\Company;
use App\Modules\Organization\Models\CompanyUser;
use App\Support\CompanyContext;
use Illuminate\Support\Collection;

/**
 * Tim IT melayani seluruh perusahaan grup, bukan hanya perusahaan tempat ia terdaftar: staf IT yang terdaftar
 * di satu perusahaan tetap menerima, melihat, dan mengerjakan tiket dari perusahaan lain. Karena role dan izin
 * selalu per perusahaan, izin anggota tim IT dibaca dari perusahaan tempat ia terdaftar lalu berlaku lintas grup.
 *
 * Pengecualian ini hanya untuk modul tiket; modul lain tetap per perusahaan aktif.
 */
final class ItTeam
{
    /** @var array<string, bool> */
    private array $can = [];

    /** @var array<int, list<int>> */
    private array $memberCompanies = [];

    public function __construct(private readonly CompanyContext $context) {}

    /**
     * Punya izin ini di salah satu perusahaan tempat pengguna terdaftar aktif.
     */
    public function can(User $user, string $permission): bool
    {
        $key = $user->getKey().'|'.$permission;

        if (array_key_exists($key, $this->can)) {
            return $this->can[$key];
        }

        $allowed = false;

        $this->eachCompany($user, function () use ($user, $permission, &$allowed): void {
            $allowed = $allowed || $user->can($permission);
        });

        return $this->can[$key] = $allowed;
    }

    /**
     * Anggota tim IT: boleh mengerjakan atau menugaskan tiket di perusahaan mana pun tempat ia terdaftar.
     */
    public function isMember(User $user): bool
    {
        return $this->can($user, 'tickets.update') || $this->can($user, 'tickets.approve');
    }

    /**
     * Perusahaan yang tiketnya boleh disentuh pengguna ini: seluruh grup untuk tim IT, selain itu
     * hanya perusahaan tempat ia terdaftar.
     *
     * @return list<int>
     */
    public function scopeCompanyIds(User $user): array
    {
        return $this->isMember($user)
            ? Company::query()->where('active', true)->pluck('id')->all()
            : $this->companyIds($user);
    }

    /**
     * Perusahaan tempat pengguna terdaftar aktif.
     *
     * @return list<int>
     */
    public function companyIds(User $user): array
    {
        return $this->memberCompanies[$user->getKey()] ??= CompanyUser::query()
            ->where('user_id', $user->getKey())->where('active', true)
            ->whereIn('company_id', Company::query()->where('active', true)->select('id'))
            ->pluck('company_id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Semua pengguna aktif di grup yang punya izin ini (di perusahaan mana pun), untuk daftar penugasan
     * dan penerima notifikasi tiket.
     *
     * @return Collection<int, User>
     */
    public function members(string $permission): Collection
    {
        return User::query()->where('active', true)
            ->whereIn('id', CompanyUser::query()->where('active', true)->select('user_id'))
            ->orderBy('name')->get()
            ->filter(fn (User $u) => $this->can($u, $permission))
            ->values();
    }

    /** Jalankan callback dalam konteks tiap perusahaan tempat pengguna terdaftar, lalu kembalikan konteks semula. */
    private function eachCompany(User $user, \Closure $callback): void
    {
        $previous = $this->context->id();

        try {
            foreach ($this->companyIds($user) as $companyId) {
                $this->context->set($companyId);
                $user->unsetRelation('roles')->unsetRelation('permissions');
                $callback($companyId);
            }
        } finally {
            $this->context->set($previous);
            $user->unsetRelation('roles')->unsetRelation('permissions');
        }
    }
}
