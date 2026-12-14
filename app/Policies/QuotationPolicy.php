<?php

namespace App\Policies;

use App\Models\User;
use App\Modules\Organization\Support\Access;
use App\Modules\Organization\Support\AccessLevel;
use App\Modules\Quotations\Models\Quotation;
use App\Support\Enums\QuotationStatus;

class QuotationPolicy
{
    public function __construct(private readonly Access $access) {}

    public function viewAny(User $user): bool
    {
        return $user->can('quotations.view');
    }

    public function view(User $user, Quotation $quotation): bool
    {
        return $user->can('quotations.view')
            && ($this->access->levelFor($user) !== AccessLevel::Own || (int) $quotation->owner_id === (int) $user->getKey());
    }

    public function create(User $user): bool
    {
        return $user->can('quotations.create');
    }

    /** Ubah, ajukan, kirim, catat keputusan customer. */
    public function update(User $user, Quotation $quotation): bool
    {
        return $user->can('quotations.update') && $this->access->canModify($user, $quotation);
    }

    public function delete(User $user, Quotation $quotation): bool
    {
        return $user->can('quotations.delete') && $quotation->status === QuotationStatus::Draft && $this->access->canModify($user, $quotation);
    }

    /** Menyetujui margin rendah: bukan pembuatnya sendiri. */
    public function approve(User $user, Quotation $quotation): bool
    {
        return $user->can('quotations.approve')
            && $this->access->levelFor($user) !== AccessLevel::Own
            && (int) $quotation->owner_id !== (int) $user->getKey()
            && $this->access->canModify($user, $quotation);
    }

    /** Hanya yang sudah lewat approval boleh diunduh sebagai dokumen untuk customer. */
    public function download(User $user, Quotation $quotation): bool
    {
        return $this->view($user, $quotation) && $quotation->status->isIssued();
    }

    /** Biaya dan margin adalah data internal: pembuat dan level non-Own saja. */
    public function seeCost(User $user, Quotation $quotation): bool
    {
        return $this->view($user, $quotation);
    }
}
