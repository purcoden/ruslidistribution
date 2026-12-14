<?php

namespace App\Modules\Tickets\Actions;

use App\Models\User;
use App\Modules\Notifications\Support\Notifier;
use App\Modules\Tickets\Models\Ticket;
use App\Modules\Tickets\Models\TicketEvent;
use App\Modules\Tickets\Support\TicketRuleException;
use Illuminate\Support\Facades\DB;

final class CancelTicket
{
    public function __construct(private readonly Notifier $notifier) {}

    /**
     * @throws TicketRuleException
     */
    public function handle(Ticket $ticket, User $actor, string $reason): Ticket
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw new TicketRuleException('Tulis alasan pembatalan.', 'reason');
        }

        DB::transaction(function () use ($ticket, $actor, $reason): void {
            $t = Ticket::query()->lockForUpdate()->findOrFail($ticket->getKey());
            $now = now();

            if (! $t->isOpen()) {
                throw new TicketRuleException('Tiket ini sudah selesai atau dibatalkan.');
            }

            // Tutup segmen yang sedang berjalan agar durasi tetap benar.
            $t->work_started_at && $t->work_seconds += (int) $t->work_started_at->diffInSeconds($now, true);
            $t->blocked_at && $t->blocked_seconds += (int) $t->blocked_at->diffInSeconds($now, true);
            $t->forceFill(['work_started_at' => null, 'blocked_at' => null, 'status' => 'cancelled', 'cancel_reason' => mb_substr($reason, 0, 250)])->save();

            (new TicketEvent(['ticket_id' => $t->getKey(), 'user_id' => $actor->getKey(), 'type' => 'cancelled', 'note' => $t->cancel_reason, 'occurred_at' => $now]))->save();
            $ticket->setRawAttributes($t->getAttributes(), true);
        });

        $this->notifier->send([$ticket->requester()->first(), $ticket->assignee()->first()], 'ticket_progress', 'Tiket dibatalkan', $ticket->number.' · '.$reason, '/tickets/'.$ticket->getKey(), $actor->getKey());

        return $ticket;
    }
}
