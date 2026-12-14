<?php

namespace App\Modules\Tickets\Actions;

use App\Models\User;
use App\Modules\Notifications\Support\Notifier;
use App\Modules\Tickets\Models\Ticket;
use App\Modules\Tickets\Models\TicketEvent;
use App\Modules\Tickets\Support\TicketRuleException;
use App\Modules\Visits\Support\OfflineTime;
use Illuminate\Support\Facades\DB;

final class ArriveTicket
{
    public function __construct(private readonly Notifier $notifier) {}

    /**
     * Tiba di cabang tujuan. Lokasi wajib. Idempoten: pencatatan kedua (mis. kirim ulang dari antrean offline) diabaikan.
     *
     * @param  array{lat?: mixed, lng?: mixed, accuracy_m?: mixed, occurred_at?: mixed, offline?: mixed}  $gps
     *
     * @throws TicketRuleException
     */
    public function handle(Ticket $ticket, User $actor, array $gps): Ticket
    {
        if (! filled($gps['lat'] ?? null) || ! filled($gps['lng'] ?? null)) {
            throw new TicketRuleException('Lokasi belum terbaca. Aktifkan GPS lalu coba lagi.', 'lat');
        }

        $recorded = false;

        DB::transaction(function () use ($ticket, $actor, $gps, &$recorded): void {
            $t = Ticket::query()->lockForUpdate()->findOrFail($ticket->getKey());

            if (! $t->onsite) {
                throw new TicketRuleException('Tiket ini bukan kunjungan ke cabang.');
            }

            if ($t->arrived_at !== null) {
                $ticket->setRawAttributes($t->getAttributes(), true);

                return;
            }

            if ($t->status !== 'in_progress' || (int) $t->assignee_id !== (int) $actor->getKey()) {
                throw new TicketRuleException('Mulai pengerjaan (berangkat) dulu sebelum mencatat tiba di cabang.');
            }

            $at = OfflineTime::resolve($gps);
            $t->forceFill(['arrived_at' => max($at, $t->started_at ?? $at), 'arrived_lat' => $gps['lat'], 'arrived_lng' => $gps['lng'], 'arrived_accuracy_m' => filled($gps['accuracy_m'] ?? null) ? (int) round((float) $gps['accuracy_m']) : null])->save();
            (new TicketEvent(['ticket_id' => $t->getKey(), 'user_id' => $actor->getKey(), 'type' => 'arrived', 'note' => $t->visitBranch()->first()?->name, 'occurred_at' => $t->arrived_at]))->save();
            $ticket->setRawAttributes($t->getAttributes(), true);
            $recorded = true;
        });

        $recorded && $this->notifier->send($ticket->requester()->first(), 'ticket_progress', 'Staf IT tiba di cabang', $ticket->number.' · '.$actor->name.' di '.($ticket->visitBranch()->first()?->name ?? 'cabang'), '/tickets/'.$ticket->getKey(), $actor->getKey());

        return $ticket;
    }
}
