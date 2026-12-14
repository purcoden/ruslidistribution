<?php

namespace App\Policies;

use App\Models\User;
use App\Modules\Customers\Models\Customer;
use App\Modules\Organization\Support\Access;
use App\Modules\Organization\Support\AccessLevel;

class CustomerPolicy
{
    public function __construct(private readonly Access $access) {}

    public function viewAny(User $user): bool
    {
        return $user->can('customers.view');
    }

    public function view(User $user, Customer $customer): bool
    {
        if (! $user->can('customers.view')) {
            return false;
        }

        return $this->access->levelFor($user) !== AccessLevel::Own || (int) $customer->owner_id === (int) $user->getKey();
    }

    public function create(User $user): bool
    {
        return $user->can('customers.create');
    }

    public function update(User $user, Customer $customer): bool
    {
        return $user->can('customers.update') && $this->access->canModify($user, $customer);
    }

    public function delete(User $user, Customer $customer): bool
    {
        return $user->can('customers.delete') && $this->access->canModify($user, $customer);
    }
}
