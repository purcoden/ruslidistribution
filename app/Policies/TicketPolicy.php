<?php

namespace App\Policies;

use App\Models\User;
use App\Modules\Organization\Support\Access;
use App\Modules\Organization\Support\AccessLevel;
use App\Modules\Tickets\Models\Ticket;
use App\Modules\Tickets\Support\ItTeam;
use App\Modules\Tickets\Support\TicketScope;

/**
 * Tim IT melayani seluruh grup, jadi izin tiket dibaca lintas perusahaan (lihat ItTeam), bukan hanya
 * dari perusahaan yang sedang aktif.
 */
class TicketPolicy
{
    public function __construct(
        private readonly Access $access,
        private readonly ItTeam $it,
        private readonly TicketScope $scope,
    ) {}

    public function viewAny(User $user): bool
    {
        return $this->it->can($user, 'tickets.view');
    }

    public function view(User $user, Ticket $ticket): bool
    {
        return $this->it->can($user, 'tickets.view')
            && ($this->scope->isStaff($user) || (int) $ticket->requester_id === (int) $user->getKey());
    }

    /** Semua karyawan boleh mengajukan tiket. */
    public function create(User $user): bool
    {
        return $this->it->can($user, 'tickets.create');
    }

    /** Leader IT menugaskan teknisi. */
    public function assign(User $user, ?Ticket $ticket = null): bool
    {
        return $this->broad($user, 'tickets.approve');
    }

    /** Membuat penugasan kunjungan ke cabang (leader IT atau staf IT). */
    public function dispatch(User $user): bool
    {
        return $this->broad($user, 'tickets.approve') || $this->broad($user, 'tickets.update');
    }

    /** Teknisi IT: mulai, kendala, lanjut, selesai. Hanya yang ditugaskan (atau mengambil tiket yang belum ditugaskan). */
    public function work(User $user, Ticket $ticket): bool
    {
        return $this->it->can($user, 'tickets.update')
            && ($ticket->assignee_id === null ? $ticket->status === 'open' : (int) $ticket->assignee_id === (int) $user->getKey());
    }

    /** Pemohon dan tim IT yang boleh melihat tiket boleh berkomentar. */
    public function comment(User $user, Ticket $ticket): bool
    {
        return $ticket->status !== 'cancelled' && $this->view($user, $ticket);
    }

    /** Pemohon (dalam batas hari) atau leader IT membuka kembali tiket yang sudah selesai. */
    public function reopen(User $user, Ticket $ticket): bool
    {
        if ($ticket->status !== 'resolved') {
            return false;
        }

        if ($this->broad($user, 'tickets.approve')) {
            return true;
        }

        return (int) $ticket->requester_id === (int) $user->getKey()
            && $ticket->resolved_at !== null && $ticket->resolved_at->gt(now()->subDays((int) config('tickets.reopen_days')));
    }

    public function cancel(User $user, Ticket $ticket): bool
    {
        if (! $ticket->isOpen()) {
            return false;
        }

        if ($this->broad($user, 'tickets.delete')) {
            return true;
        }

        return (int) $ticket->requester_id === (int) $user->getKey() && $ticket->status === 'open' && $ticket->started_at === null;
    }

    /** Laporan IT: Leader IT, HRD, GA, admin, direksi. */
    public function report(User $user): bool
    {
        return $this->broad($user, 'tickets.export');
    }

    /**
     * Izin yang hanya boleh dipakai pemegang data cabang/perusahaan. Anggota tim IT selalu lolos karena
     * role IT bercakupan cabang di perusahaan tempat ia terdaftar, yang bisa berbeda dari perusahaan aktif.
     */
    private function broad(User $user, string $permission): bool
    {
        return $this->it->can($user, $permission)
            && ($this->it->isMember($user) || $this->access->levelFor($user) !== AccessLevel::Own);
    }
}
