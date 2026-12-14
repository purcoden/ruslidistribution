<?php

namespace App\Policies;

use App\Models\User;
use App\Modules\Organization\Support\Access;
use App\Modules\Organization\Support\AccessLevel;
use App\Modules\Quotations\Models\RateInquiry;

class RateInquiryPolicy
{
    public function __construct(private readonly Access $access) {}

    public function viewAny(User $user): bool
    {
        return $user->can('rate_inquiries.view');
    }

    public function view(User $user, RateInquiry $inquiry): bool
    {
        return $user->can('rate_inquiries.view')
            && ($this->access->levelFor($user) !== AccessLevel::Own || (int) $inquiry->requested_by === (int) $user->getKey());
    }

    public function create(User $user): bool
    {
        return $user->can('rate_inquiries.create');
    }

    /** Tim pricing: supervisor/manager cabang atau admin. Sales tidak menjawab permintaannya sendiri. */
    public function answer(User $user, RateInquiry $inquiry): bool
    {
        return $user->can('rate_inquiries.update')
            && $this->access->levelFor($user) !== AccessLevel::Own
            && $this->access->canModify($user, $inquiry, 'requested_by');
    }

    public function close(User $user, RateInquiry $inquiry): bool
    {
        return $this->view($user, $inquiry) && $user->can('rate_inquiries.update')
            && $this->access->canModify($user, $inquiry, 'requested_by');
    }
}
