<?php

namespace App\Policies;

use App\Models\User;
use App\Modules\Campaigns\Models\WaMessage;
use App\Modules\Organization\Support\Access;
use App\Modules\Organization\Support\AccessLevel;

class WaMessagePolicy
{
    public function __construct(private readonly Access $access) {}

    public function viewAny(User $user): bool
    {
        return $user->can('wa_inbox.view');
    }

    public function view(User $user, WaMessage $message): bool
    {
        if (! $user->can('wa_inbox.view')) {
            return false;
        }

        return $this->access->levelFor($user) !== AccessLevel::Own
            || (int) $message->waNumber()->first()?->user_id === (int) $user->getKey();
    }

    public function handle(User $user, WaMessage $message): bool
    {
        return $user->can('wa_inbox.create') && $this->view($user, $message);
    }
}
