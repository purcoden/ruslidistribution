<?php

namespace App\Policies;

use App\Models\User;
use App\Modules\Organization\Support\Access;
use App\Modules\Organization\Support\AccessLevel;
use App\Modules\Tasks\Models\Task;

class TaskPolicy
{
    public function __construct(private readonly Access $access) {}

    public function viewAny(User $user): bool
    {
        return $user->can('tasks.view');
    }

    public function create(User $user): bool
    {
        return $user->can('tasks.create');
    }

    public function update(User $user, Task $task): bool
    {
        if (! $user->can('tasks.update')) {
            return false;
        }

        return $this->access->levelFor($user) !== AccessLevel::Own || (int) $task->assignee_id === (int) $user->getKey();
    }
}
