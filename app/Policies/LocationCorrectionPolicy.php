<?php

namespace App\Policies;

use App\Models\User;
use App\Modules\Organization\Support\Access;
use App\Modules\Organization\Support\AccessLevel;
use App\Modules\Visits\Models\LocationCorrection;

class LocationCorrectionPolicy
{
    public function __construct(private readonly Access $access) {}

    public function viewAny(User $user): bool
    {
        return $user->can('visits.approve') && $this->access->levelFor($user) !== AccessLevel::Own;
    }

    public function decide(User $user, LocationCorrection $correction): bool
    {
        return $this->viewAny($user)
            && (int) $correction->requested_by !== (int) $user->getKey()
            && $this->access->canModify($user, $correction->customer);
    }
}
