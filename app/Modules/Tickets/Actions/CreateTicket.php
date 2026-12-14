<?php

namespace App\Modules\Tickets\Actions;

use App\Models\User;
use App\Modules\Notifications\Support\Notifier;
use App\Modules\Tickets\Models\Ticket;
use App\Modules\Tickets\Models\TicketEvent;
use App\Modules\Tickets\Support\ItTeam;
use App\Modules\Tickets\Support\TicketAttachmentStore;
use App\Modules\Tickets\Support\TicketRuleException;
use App\Support\CompanyContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class CreateTicket
{
    public function __construct(private readonly CompanyContext $context, private readonly Notifier $notifier, private readonly AssignTicket $assign, private readonly ItTeam $it, private readonly TicketAttachmentStore $files) {}

    /**
     * @param  array{title: string, category: string, priority?: string, description?: ?string, location?: ?string, contact_phone?: ?string, onsite?: bool, visit_branch_id?: mixed, visit_at?: mixed, assignee_id?: mixed, attachments?: iterable<UploadedFile>}  $input
     */
    public function handle(User $actor, array $input): Ticket
    {
        $assigneeId = filled($input['assignee_id'] ?? null) ? (int) $input['assignee_id'] : null;

        if ($assigneeId !== null && ! Gate::forUser($actor)->allows('assign', Ticket::class)) {
            throw new TicketRuleException('Anda tidak berhak memilih staf IT. Biarkan kosong agar leader IT yang menugaskan.', 'assignee_id');
        }

        $onsite = (bool) ($input['onsite'] ?? false) && filled($input['visit_branch_id'] ?? null);

        $ticket = DB::transaction(function () use ($actor, $input, $onsite): Ticket {
            $ticket = new Ticket([
                'branch_id' => $actor->membershipFor($this->context->id())?->branch_id, 'requester_id' => $actor->getKey(), 'title' => $input['title'],
                'category' => $input['category'], 'priority' => $input['priority'] ?? 'normal', 'description' => $input['description'] ?? null,
                'location' => $input['location'] ?? null, 'contact_phone' => $input['contact_phone'] ?? ($actor->phone ?? null),
                'onsite' => $onsite, 'visit_branch_id' => $onsite ? (int) $input['visit_branch_id'] : null, 'visit_at' => $onsite && filled($input['visit_at'] ?? null) ? CarbonImmutable::parse($input['visit_at']) : null,
            ]);
            $ticket->requester_id = $actor->getKey();
            $ticket->number = $this->nextNumber();
            $ticket->save();

            $created = $this->event($ticket, $actor, 'created');
            $this->files->store($ticket, $actor, $input['attachments'] ?? [], $created);

            return $ticket;
        });

        if ($assigneeId !== null) {
            return $this->assign->handle($ticket, $actor, $assigneeId);
        }

        $this->notifier->send(
            $this->it->members('tickets.update'), 'ticket_request', $onsite ? 'Penugasan kunjungan cabang' : 'Tiket IT baru',
            $ticket->number.' · '.$ticket->title.($onsite ? ' ('.$ticket->visitBranch()->first()?->name.')' : ' ('.$ticket->priorityLabel().')'), '/tickets/'.$ticket->getKey(), $actor->getKey(),
        );

        return $ticket;
    }

    private function event(Ticket $ticket, User $actor, string $type): TicketEvent
    {
        $event = new TicketEvent(['ticket_id' => $ticket->getKey(), 'user_id' => $actor->getKey(), 'type' => $type, 'occurred_at' => now()]);
        $event->save();

        return $event;
    }

    private function nextNumber(): string
    {
        $company = $this->context->current();
        $period = now()->format('Ym');
        $row = DB::table('ticket_sequences')->where('company_id', $company->getKey())->where('period', $period)->lockForUpdate()->first();

        if ($row) {
            $next = $row->last + 1;
            DB::table('ticket_sequences')->where('id', $row->id)->update(['last' => $next]);
        } else {
            $next = 1;
            DB::table('ticket_sequences')->insert(['company_id' => $company->getKey(), 'period' => $period, 'last' => 1]);
        }

        return sprintf('TKT/%s/%s/%04d', $company->code, $period, $next);
    }
}
