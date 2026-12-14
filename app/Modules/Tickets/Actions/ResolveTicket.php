<?php

namespace App\Modules\Tickets\Actions;

use App\Models\User;
use App\Modules\Notifications\Support\Notifier;
use App\Modules\Tickets\Models\Ticket;
use App\Modules\Tickets\Models\TicketEvent;
use App\Modules\Tickets\Support\TicketRuleException;
use Illuminate\Support\Facades\DB;

final class ResolveTicket
{
    public function __construct(private readonly Notifier $notifier) {}

    /**
     * Selesai pengerjaan: menutup segmen kerja dan menyimpan solusi.
     *
     * @throws TicketRuleException
     */
    public function handle(Ticket $ticket, User $actor, string $resolution): Ticket
    {
        $resolution = trim($resolution);

        if ($resolution === '') {
            throw new TicketRuleException('Tulis tindakan atau solusi yang dilakukan.', 'resolution');
        }

        DB::transaction(function () use ($ticket, $actor, $resolution): void {
            $t = Ticket::query()->lockForUpdate()->findOrFail($ticket->getKey());
            $now = now();

            if ($t->status !== 'in_progress' || (int) $t->assignee_id !== (int) $actor->getKey()) {
                throw new TicketRuleException($t->status === 'open' ? 'Mulai pengerjaan dulu supaya durasinya terhitung.' : 'Hanya tiket yang sedang Anda kerjakan yang bisa diselesaikan.');
            }

            $t->work_seconds += (int) $t->work_started_at->diffInSeconds($now, true);
            $t->work_started_at = null;
            $t->resolved_at = $now;
            $t->resolution = mb_substr($resolution, 0, 2000);
            $t->status = 'resolved';
            $t->save();

            (new TicketEvent(['ticket_id' => $t->getKey(), 'user_id' => $actor->getKey(), 'type' => 'resolved', 'note' => $t->resolution, 'occurred_at' => $now]))->save();
            $ticket->setRawAttributes($t->getAttributes(), true);
        });

        $this->notifier->send($ticket->requester()->first(), 'ticket_progress', 'Tiket Anda selesai', $ticket->number.' · '.$ticket->title, '/tickets/'.$ticket->getKey(), $actor->getKey());

        return $ticket;
    }
}
