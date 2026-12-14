<?php

namespace App\Modules\Tickets\Actions;

use App\Models\User;
use App\Modules\Notifications\Support\Notifier;
use App\Modules\Tickets\Models\Ticket;
use App\Modules\Tickets\Models\TicketEvent;
use App\Modules\Tickets\Support\ItTeam;
use App\Modules\Tickets\Support\TicketRuleException;
use Illuminate\Support\Facades\DB;

final class ReopenTicket
{
    public function __construct(private readonly Notifier $notifier, private readonly ItTeam $it) {}

    /**
     * Buka kembali tiket yang sudah selesai karena kendalanya muncul lagi. Durasi kerja yang lama tetap
     * terhitung; tiket kembali ke antrean dan staf yang sama (bila ada) diberi tahu.
     *
     * @throws TicketRuleException
     */
    public function handle(Ticket $ticket, User $actor, string $reason): Ticket
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw new TicketRuleException('Tulis alasan membuka kembali, misalnya kendalanya muncul lagi.', 'reason');
        }

        DB::transaction(function () use ($ticket, $actor, $reason): void {
            $t = Ticket::query()->lockForUpdate()->findOrFail($ticket->getKey());

            if ($t->status !== 'resolved') {
                throw new TicketRuleException('Hanya tiket yang sudah selesai yang bisa dibuka kembali.');
            }

            $t->forceFill(['status' => 'open', 'resolved_at' => null, 'work_started_at' => null, 'reopen_count' => $t->reopen_count + 1])->save();
            (new TicketEvent(['ticket_id' => $t->getKey(), 'user_id' => $actor->getKey(), 'type' => 'reopened', 'note' => mb_substr($reason, 0, 1000), 'occurred_at' => now()]))->save();
            $ticket->setRawAttributes($t->getAttributes(), true);
        });

        $recipients = $ticket->assignee_id ? [$ticket->assignee()->first()] : $this->it->members('tickets.update');
        $this->notifier->send($recipients, 'ticket_request', 'Tiket dibuka kembali', $ticket->number.' · '.mb_substr($reason, 0, 120), '/tickets/'.$ticket->getKey(), $actor->getKey());

        return $ticket;
    }
}
