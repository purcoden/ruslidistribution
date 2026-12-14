<?php

namespace App\Modules\Tickets\Actions;

use App\Models\User;
use App\Modules\Notifications\Support\Notifier;
use App\Modules\Tickets\Models\Ticket;
use App\Modules\Tickets\Models\TicketEvent;
use App\Modules\Tickets\Support\TicketRuleException;
use Illuminate\Support\Facades\DB;

final class BlockTicket
{
    public function __construct(private readonly Notifier $notifier) {}

    /**
     * Jeda pengerjaan karena kendala. Durasi kerja berhenti dihitung; waktu terkendala mulai dihitung.
     *
     * @throws TicketRuleException
     */
    public function handle(Ticket $ticket, User $actor, string $reason): Ticket
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw new TicketRuleException('Tulis alasan kendala.', 'reason');
        }

        DB::transaction(function () use ($ticket, $actor, $reason): void {
            $t = Ticket::query()->lockForUpdate()->findOrFail($ticket->getKey());
            $now = now();

            if ($t->status !== 'in_progress' || (int) $t->assignee_id !== (int) $actor->getKey()) {
                throw new TicketRuleException('Hanya tiket yang sedang Anda kerjakan yang bisa diberi kendala.');
            }

            $t->work_seconds += (int) $t->work_started_at->diffInSeconds($now, true);
            $t->work_started_at = null;
            $t->blocked_at = $now;
            $t->block_count++;
            $t->status = 'blocked';
            $t->save();

            (new TicketEvent(['ticket_id' => $t->getKey(), 'user_id' => $actor->getKey(), 'type' => 'blocked', 'note' => mb_substr($reason, 0, 1000), 'occurred_at' => $now]))->save();
            $ticket->setRawAttributes($t->getAttributes(), true);
        });

        $this->notifier->send($ticket->requester()->first(), 'ticket_progress', 'Pengerjaan tiket terkendala', $ticket->number.' · '.mb_substr($reason, 0, 120), '/tickets/'.$ticket->getKey(), $actor->getKey());

        return $ticket;
    }
}
