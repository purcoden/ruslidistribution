<?php

namespace App\Policies;

use App\Models\User;
use App\Modules\Campaigns\Models\WaNumber;
use App\Modules\Organization\Support\Access;
use App\Modules\Organization\Support\AccessLevel;

class WaNumberPolicy
{
    public function __construct(private readonly Access $access) {}

    public function viewAny(User $user): bool
    {
        return $user->can('wa_numbers.view');
    }

    public function create(User $user): bool
    {
        return $user->can('wa_numbers.create') && $this->access->levelFor($user) !== AccessLevel::Own;
    }

    /** Aktif/nonaktif: sales untuk nomornya sendiri, supervisor/manager/admin untuk semua nomor perusahaan. */
    public function update(User $user, WaNumber $number): bool
    {
        if (! $user->can('wa_numbers.update')) {
            return false;
        }

        return $this->access->levelFor($user) !== AccessLevel::Own || (int) $number->user_id === (int) $user->getKey();
    }
}
