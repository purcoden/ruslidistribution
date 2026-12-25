<?php

namespace App\Support;

use App\Models\User;

/**
 * Permission checks for a record's company. Screens only open records of the active company; checks in other
 * companies are for work outside a screen, such as choosing who to notify.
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
     * A record of another company is "not found" until the user switches to that company.
     */
    public function authorize(User $user, string $permission, int $companyId): void
    {
        abort_unless($companyId === $this->context->id(), 404);
        abort_unless($user->can($permission), 403);
    }
}
