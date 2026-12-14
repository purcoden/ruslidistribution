<?php

namespace App\Policies;

use App\Models\User;
use App\Modules\Messenger\Models\MessengerTask;
use App\Modules\Organization\Support\Access;
use App\Modules\Organization\Support\AccessLevel;

class MessengerTaskPolicy
{
    public function __construct(private readonly Access $access) {}

    public function viewAny(User $user): bool
    {
        return $user->can('messenger.view');
    }

    /** Level Own hanya melihat tugas yang ia minta atau kerjakan; level lain melihat seluruh perusahaan aktif. */
    public function view(User $user, MessengerTask $task): bool
    {
        return $user->can('messenger.view') && ($this->access->levelFor($user) !== AccessLevel::Own
            || (int) $task->assignee_id === (int) $user->getKey() || (int) $task->requested_by === (int) $user->getKey());
    }

    public function create(User $user): bool
    {
        return $user->can('messenger.create');
    }

    public function assign(User $user, ?MessengerTask $task = null): bool
    {
        return $user->can('messenger.approve') && $this->access->levelFor($user) !== AccessLevel::Own;
    }

    /** Hanya messenger yang ditugaskan yang mengerjakan checkpoint. */
    public function perform(User $user, MessengerTask $task): bool
    {
        return $user->can('messenger.update') && (int) $task->assignee_id === (int) $user->getKey();
    }

    public function cancel(User $user, MessengerTask $task): bool
    {
        if (! $task->isOpen()) {
            return false;
        }

        if ($user->can('messenger.delete') && $this->access->levelFor($user) !== AccessLevel::Own) {
            return true;
        }

        return (int) $task->requested_by === (int) $user->getKey() && in_array($task->status, ['requested', 'assigned'], true);
    }

    public function report(User $user): bool
    {
        return $user->can('messenger.export') && $this->access->levelFor($user) !== AccessLevel::Own;
    }
}
