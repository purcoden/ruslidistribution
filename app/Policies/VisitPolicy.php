<?php

namespace App\Policies;

use App\Models\User;
use App\Modules\Organization\Support\Access;
use App\Modules\Organization\Support\AccessLevel;
use App\Modules\Visits\Models\Visit;

class VisitPolicy
{
    public function __construct(private readonly Access $access) {}

    public function viewAny(User $user): bool
    {
        return $user->can('visits.view');
    }

    public function view(User $user, Visit $visit): bool
    {
        return $user->can('visits.view')
            && ($this->access->levelFor($user) !== AccessLevel::Own || (int) $visit->user_id === (int) $user->getKey());
    }

    public function create(User $user): bool
    {
        return $user->can('visits.create');
    }

    /** Check-in/out hanya oleh pemilik kunjungan. */
    public function perform(User $user, Visit $visit): bool
    {
        return $user->can('visits.update') && (int) $visit->user_id === (int) $user->getKey();
    }

    /** Menyetujui jadwal dan mereview temuan: supervisor/manager cabangnya atau admin, bukan pemilik kunjungan. */
    public function decide(User $user, Visit $visit): bool
    {
        return $user->can('visits.approve')
            && $this->access->levelFor($user) !== AccessLevel::Own
            && (int) $visit->user_id !== (int) $user->getKey()
            && $this->access->canModify($user, $visit, 'user_id');
    }
}
