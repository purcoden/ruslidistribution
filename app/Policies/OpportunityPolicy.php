<?php

namespace App\Policies;

use App\Models\User;
use App\Modules\Organization\Support\Access;
use App\Modules\Organization\Support\AccessLevel;
use App\Modules\Pipeline\Models\Opportunity;

class OpportunityPolicy
{
    public function __construct(private readonly Access $access) {}

    public function viewAny(User $user): bool
    {
        return $user->can('pipeline.view');
    }

    public function view(User $user, Opportunity $opportunity): bool
    {
        if (! $user->can('pipeline.view')) {
            return false;
        }

        return $this->access->levelFor($user) !== AccessLevel::Own || (int) $opportunity->owner_id === (int) $user->getKey();
    }

    public function create(User $user): bool
    {
        return $user->can('pipeline.create');
    }

    public function update(User $user, Opportunity $opportunity): bool
    {
        return $user->can('pipeline.update') && $this->access->canModify($user, $opportunity);
    }

    /**
     * Menugaskan lead ke sales di Inbox Lead.
     */
    public function assign(User $user, Opportunity $opportunity): bool
    {
        return $user->can('lead_inbox.update') && $this->access->levelFor($user) !== AccessLevel::Own;
    }
}
