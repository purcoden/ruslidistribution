<?php

namespace App\Modules\Tickets\Actions;

use App\Models\User;
use App\Modules\Notifications\Support\Notifier;
use App\Modules\Tickets\Models\Ticket;
use App\Modules\Tickets\Models\TicketEvent;
use App\Modules\Tickets\Support\ItTeam;
use App\Modules\Tickets\Support\TicketAttachmentStore;
use App\Modules\Tickets\Support\TicketRuleException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

final class CommentTicket
{
    public function __construct(private readonly Notifier $notifier, private readonly ItTeam $it, private readonly TicketAttachmentStore $files) {}

    /**
     * Komentar dua arah antara pemohon dan tim IT, boleh disertai lampiran.
     *
     * @param  iterable<UploadedFile>  $attachments
     *
     * @throws TicketRuleException
     */
    public function handle(Ticket $ticket, User $actor, string $body, iterable $attachments = []): TicketEvent
    {
        $body = trim($body);
        $attachments = collect($attachments)->filter()->values();

        if ($body === '' && $attachments->isEmpty()) {
            throw new TicketRuleException('Tulis komentar atau lampirkan berkas.', 'body');
        }

        if ($ticket->status === 'cancelled') {
            throw new TicketRuleException('Tiket yang dibatalkan tidak bisa dikomentari.', 'body');
        }

        $event = DB::transaction(function () use ($ticket, $actor, $body, $attachments): TicketEvent {
            $event = new TicketEvent(['ticket_id' => $ticket->getKey(), 'user_id' => $actor->getKey(), 'type' => 'comment', 'note' => mb_substr($body, 0, 2000), 'occurred_at' => now()]);
            $event->save();
            $this->files->store($ticket, $actor, $attachments, $event);

            return $event;
        });

        // Pemohon menulis -> staf IT (yang ditugaskan, atau seluruh tim bila belum); staf IT menulis -> pemohon.
        $toRequester = (int) $ticket->requester_id !== (int) $actor->getKey();
        $recipients = $toRequester
            ? [$ticket->requester()->first()]
            : ($ticket->assignee_id ? [$ticket->assignee()->first()] : $this->it->members('tickets.update'));

        $this->notifier->send($recipients, 'ticket_comment', 'Komentar baru di tiket', $ticket->number.' · '.$actor->name.': '.mb_substr($body !== '' ? $body : 'mengirim lampiran', 100), '/tickets/'.$ticket->getKey(), $actor->getKey());

        return $event;
    }
}
