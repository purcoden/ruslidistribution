<?php

namespace App\Policies;

use App\Models\User;
use App\Modules\Documents\Models\Document;
use Illuminate\Support\Facades\Gate;

class DocumentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('documents.view');
    }

    /** Berkas boleh dibuka siapa pun yang boleh melihat customer-nya. */
    public function view(User $user, Document $document): bool
    {
        return $user->can('documents.view') && Gate::forUser($user)->allows('view', $document->customer()->first());
    }

    /** Hapus butuh izin delete dan hak mengubah customer (cabang/pemilik). */
    public function delete(User $user, Document $document): bool
    {
        return $user->can('documents.delete') && Gate::forUser($user)->allows('update', $document->customer()->first());
    }
}
