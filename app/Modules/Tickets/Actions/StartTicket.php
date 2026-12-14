<?php

namespace App\Modules\Tickets\Actions;

use App\Models\User;
use App\Modules\Notifications\Support\Notifier;
use App\Modules\Tickets\Models\Ticket;
use App\Modules\Tickets\Models\TicketEvent;
use App\Modules\Tickets\Support\TicketRuleException;
use Illuminate\Support\Facades\DB;

final class StartTicket
{
    public function __construct(private readonly Notifier $notifier) {}

    /**
     * Mulai pengerjaan (mengambil tiket bila belum ditugaskan) atau lanjut setelah terkendala.
     *
     * @throws TicketRuleException
     */
    public function handle(Ticket $ticket, User $actor): Ticket
    {
        $resumed = false;

        DB::transaction(function () use ($ticket, $actor, &$resumed): void {
            $t = Ticket::query()->lockForUpdate()->findOrFail($ticket->getKey());
            $now = now();

            if (! in_array($t->status, ['open', 'blocked'], true)) {
                throw new TicketRuleException($t->status === 'in_progress' ? 'Tiket ini sudah dikerjakan.' : 'Tiket ini sudah selesai atau dibatalkan.');
            }

            if ($t->assignee_id !== null && (int) $t->assignee_id !== (int) $actor->getKey()) {
                throw new TicketRuleException('Tiket ini ditugaskan ke staf IT lain.');
            }

            if ($t->status === 'blocked') {
                $resumed = true;
                $t->blocked_seconds += (int) $t->blocked_at->diffInSeconds($now, true);
                $t->blocked_at = null;
            }

            if ($t->assignee_id === null) {
                $t->assignee_id = $actor->getKey();
                $t->assigned_by = $actor->getKey();
                $t->assigned_at = $now;
            }

            // Tiket yang pernah dikerjakan (dibuka kembali atau dialihkan) dilanjutkan, bukan dimulai dari awal.
            $resumed = $resumed || $t->started_at !== null;
            $t->started_at ??= $now;
            $t->work_started_at = $now;
            $t->status = 'in_progress';
            $t->save();

            (new TicketEvent(['ticket_id' => $t->getKey(), 'user_id' => $actor->getKey(), 'type' => $resumed ? 'resumed' : 'started', 'occurred_at' => $now]))->save();
            $ticket->setRawAttributes($t->getAttributes(), true);
        });

        $this->notifier->send($ticket->requester()->first(), 'ticket_progress', $resumed ? 'Pengerjaan tiket dilanjutkan' : 'Tiket Anda mulai dikerjakan', $ticket->number.' · '.$ticket->title.' oleh '.$actor->name, '/tickets/'.$ticket->getKey(), $actor->getKey());

        return $ticket;
    }
}
