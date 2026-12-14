<?php

namespace App\Modules\Pipeline\Support;

use App\Models\User;
use App\Modules\Organization\Models\CompanyUser;
use App\Modules\Pipeline\Models\Opportunity;
use App\Support\CompanyContext;
use App\Support\Enums\Role;
use Illuminate\Support\Collection;

/**
 * Saran penugasan lead: sales di cabang yang sama dengan beban opportunity terbuka paling ringan.
 * Sales tanpa cabang tertentu bisa menerima lead dari cabang mana pun. Bila tidak ada sales yang
 * cocok di cabang itu, kandidatnya seluruh sales perusahaan.
 */
final class LeadAssigner
{
    public function __construct(private readonly CompanyContext $context) {}

    /**
     * Sales aktif di perusahaan aktif, opsional dibatasi cabang.
     *
     * @return Collection<int, User>
     */
    public function candidates(?int $branchId = null): Collection
    {
        $companyId = $this->context->id();

        return User::query()
            ->role(Role::Sales->value)
            ->where('users.active', true)
            ->whereHas('memberships', function ($q) use ($companyId, $branchId): void {
                $q->where('company_id', $companyId)->where('active', true);

                if ($branchId !== null) {
                    $q->where('branch_id', $branchId);
                }
            })
            ->orderBy('users.id')
            ->get();
    }

    /**
     * Semua data yang dibutuhkan untuk menyarankan banyak lead sekaligus, diambil dengan sedikit kueri.
     *
     * @return array{users: Collection<int, User>, branches: array<int, ?int>, load: array<int, int>}
     */
    public function pool(): array
    {
        $users = $this->candidates()->keyBy('id');

        $branches = CompanyUser::query()
            ->where('company_id', $this->context->id())
            ->where('active', true)
            ->whereIn('user_id', $users->keys())
            ->pluck('branch_id', 'user_id')
            ->all();

        return ['users' => $users, 'branches' => $branches, 'load' => $this->workload($users)];
    }

    /**
     * Jumlah opportunity terbuka per user id.
     *
     * @param  Collection<int, User>  $users
     * @return array<int, int>
     */
    public function workload(Collection $users): array
    {
        return Opportunity::query()
            ->whereIn('owner_id', $users->modelKeys())
            ->whereNotIn('stage', ['won', 'lost'])
            ->selectRaw('owner_id, count(*) as total')
            ->groupBy('owner_id')
            ->pluck('total', 'owner_id')
            ->map(fn ($total) => (int) $total)
            ->all();
    }

    /**
     * @param  array{users: Collection<int, User>, branches: array<int, ?int>, load: array<int, int>}  $pool
     * @param  array<int, int>  $reserved  lead yang sudah dijatah dalam simulasi ini
     */
    public function pick(Opportunity $opportunity, array $pool, array $reserved = []): ?User
    {
        $users = $pool['users'];

        if ($opportunity->branch_id !== null) {
            $inBranch = $users->filter(function (User $user) use ($pool, $opportunity): bool {
                $branch = $pool['branches'][$user->getKey()] ?? null;

                return $branch === null || (int) $branch === (int) $opportunity->branch_id;
            });

            // Utamakan sales yang memang ditempatkan di cabang itu.
            $exact = $inBranch->filter(fn (User $u) => ($pool['branches'][$u->getKey()] ?? null) !== null);
            $users = $exact->isNotEmpty() ? $exact : ($inBranch->isNotEmpty() ? $inBranch : $users);
        }

        return $users
            ->sortBy(fn (User $user) => [($pool['load'][$user->getKey()] ?? 0) + ($reserved[$user->getKey()] ?? 0), $user->getKey()])
            ->first();
    }

    public function suggest(Opportunity $opportunity): ?User
    {
        return $this->pick($opportunity, $this->pool());
    }
}
