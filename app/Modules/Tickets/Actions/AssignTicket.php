<?php

namespace App\Modules\Tickets\Actions;

use App\Models\User;
use App\Modules\Notifications\Support\Notifier;
use App\Modules\Tickets\Models\Ticket;
use App\Modules\Tickets\Models\TicketEvent;
use App\Modules\Tickets\Support\ItTeam;
use App\Modules\Tickets\Support\TicketRuleException;
use Illuminate\Support\Facades\DB;

final class AssignTicket
{
    public function __construct(private readonly Notifier $notifier, private readonly ItTeam $it) {}

    /** Staf IT di seluruh grup (izin tickets.update di perusahaan mana pun tempat ia terdaftar). */
    public function candidates()
    {
        return $this->it->members('tickets.update');
    }

    /**
     * @throws TicketRuleException
     */
    public function handle(Ticket $ticket, User $actor, int $assigneeId): Ticket
    {
        $assignee = $this->candidates()->firstWhere('id', $assigneeId);

        if ($assignee === null) {
            throw new TicketRuleException('Pilih staf IT yang aktif.', 'assignee_id');
        }

        DB::transaction(function () use ($ticket, $actor, $assignee): void {
            $fresh = Ticket::query()->lockForUpdate()->findOrFail($ticket->getKey());

            if (! $fresh->isOpen()) {
                throw new TicketRuleException('Tiket yang sudah selesai atau dibatalkan tidak bisa dialihkan.');
            }

            if ((int) $fresh->assignee_id === (int) $assignee->getKey()) {
                throw new TicketRuleException('Tiket ini sudah ditugaskan ke '.$assignee->name.'.', 'assignee_id');
            }

            $now = now();
            $note = $assignee->name;

            // Dialihkan saat berjalan: tutup segmen kerja dan kendala yang sedang berlangsung supaya durasi tetap benar,
            // lalu tiket kembali ke antrean untuk staf baru. Kunjungan cabang perlu dicatat tiba ulang oleh staf baru.
            if ($fresh->assignee_id !== null && $fresh->status !== 'open') {
                $previous = $fresh->assignee()->first()?->name ?? 'staf sebelumnya';
                $fresh->work_started_at && $fresh->work_seconds += (int) $fresh->work_started_at->diffInSeconds($now, true);
                $fresh->blocked_at && $fresh->blocked_seconds += (int) $fresh->blocked_at->diffInSeconds($now, true);
                $fresh->forceFill(['work_started_at' => null, 'blocked_at' => null, 'status' => 'open', 'arrived_at' => null, 'arrived_lat' => null, 'arrived_lng' => null, 'arrived_accuracy_m' => null]);
                $note = 'Dialihkan dari '.$previous.' ke '.$assignee->name;
            }

            $fresh->forceFill(['assignee_id' => $assignee->getKey(), 'assigned_by' => $actor->getKey(), 'assigned_at' => $now])->save();
            (new TicketEvent(['ticket_id' => $fresh->getKey(), 'user_id' => $actor->getKey(), 'type' => 'assigned', 'note' => $note, 'occurred_at' => $now]))->save();
            $ticket->setRawAttributes($fresh->getAttributes(), true);
        });

        $this->notifier->send($assignee, 'ticket_assigned', $ticket->onsite ? 'Penugasan kunjungan cabang untuk Anda' : 'Tiket IT untuk Anda', $ticket->number.' · '.$ticket->title.($ticket->onsite ? ' ('.$ticket->visitBranch()->first()?->name.')' : ''), '/tickets/'.$ticket->getKey(), $actor->getKey());

        return $ticket->refresh();
    }
}
