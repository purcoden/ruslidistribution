<?php

namespace App\Policies;

use App\Models\User;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Organization\Support\Access;
use App\Modules\Organization\Support\AccessLevel;

class CampaignPolicy
{
    public function __construct(private readonly Access $access) {}

    public function viewAny(User $user): bool
    {
        return $user->can('campaigns.view');
    }

    public function view(User $user, Campaign $campaign): bool
    {
        return $user->can('campaigns.view')
            && ($this->access->levelFor($user) !== AccessLevel::Own || (int) $campaign->owner_id === (int) $user->getKey());
    }

    public function create(User $user): bool
    {
        return $user->can('campaigns.create');
    }

    /** Pemilik mengelola campaign miliknya (ubah, jadwalkan, jeda, batalkan); supervisor/manager lewat izin update + cabang. */
    public function manage(User $user, Campaign $campaign): bool
    {
        if ((int) $campaign->owner_id === (int) $user->getKey()) {
            return $user->can('campaigns.create');
        }

        return $user->can('campaigns.update') && $this->access->canModify($user, $campaign);
    }

    public function approve(User $user, Campaign $campaign): bool
    {
        return $user->can('campaigns.approve')
            && $this->access->levelFor($user) !== AccessLevel::Own
            && (int) $campaign->owner_id !== (int) $user->getKey()
            && $this->access->canModify($user, $campaign);
    }
}
