<?php

namespace App\Support;

use App\Models\User;
use App\Modules\Organization\Models\Company;
use Illuminate\Support\Collection;

/**
 * Permission checks in companies other than the active one. Warehouse screens list every company the
 * user may see, and actions on a document follow the document's company, not the active one.
 */
final class CompanyAccess
{
    /** @var array<string, bool> */
    private array $cache = [];

    public function __construct(private readonly CompanyContext $context) {}

    public function can(User $user, string $permission, int $companyId): bool
    {
        if ($companyId === $this->context->id()) {
            return $user->can($permission);
        }

        return $this->cache["{$user->id}:{$companyId}:{$permission}"] ??= $this->context->using($companyId, function () use ($user, $permission): bool {
            $user->unsetRelation('roles')->unsetRelation('permissions');

            return tap($user->can($permission), fn () => $user->unsetRelation('roles')->unsetRelation('permissions'));
        });
    }

    /**
     * @return Collection<int, Company> active companies of the user where they hold the permission
     */
    public function companiesWith(User $user, string $permission): Collection
    {
        return $user->companies()->get()->filter(fn (Company $c) => $this->can($user, $permission, $c->id))->values();
    }

    public function authorize(User $user, string $permission, int $companyId): void
    {
        abort_unless($user->membershipFor($companyId) && $this->can($user, $permission, $companyId), 403);
    }
}
