<?php

namespace App\Modules\Messenger\Actions;

use App\Models\User;
use App\Modules\Messenger\Models\MessengerStop;
use App\Modules\Messenger\Models\MessengerTask;
use App\Modules\Messenger\Support\MessengerRuleException;
use App\Modules\Notifications\Support\Notifier;
use App\Support\CompanyContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class CreateMessengerTask
{
    public function __construct(private readonly CompanyContext $context, private readonly AssignMessengerTask $assign, private readonly Notifier $notifier) {}

    /**
     * @param  array{title: string, kind: string, priority?: string, notes?: ?string, due_at?: mixed, branch_id?: mixed, assignee_id?: mixed, proof?: array<string, bool>, stops: list<array<string, mixed>>}  $input
     *
     * @throws MessengerRuleException
     */
    public function handle(User $actor, array $input): MessengerTask
    {
        $stops = array_values($input['stops'] ?? []);

        if ($stops === [] || count($stops) > 8) {
            throw new MessengerRuleException('Isi 1 sampai 8 tujuan.', 'stops');
        }

        $assigneeId = filled($input['assignee_id'] ?? null) ? (int) $input['assignee_id'] : null;

        if ($assigneeId !== null && ! Gate::forUser($actor)->allows('assign', MessengerTask::class)) {
            throw new MessengerRuleException('Anda tidak berhak memilih messenger. Biarkan kosong agar koordinator yang menugaskan.', 'assignee_id');
        }

        $task = DB::transaction(function () use ($actor, $input, $stops): MessengerTask {
            $task = new MessengerTask([
                'branch_id' => filled($input['branch_id'] ?? null) ? (int) $input['branch_id'] : $actor->membershipFor($this->context->id())?->branch_id,
                'requested_by' => $actor->getKey(), 'title' => $input['title'], 'kind' => $input['kind'], 'priority' => $input['priority'] ?? 'normal',
                'notes' => $input['notes'] ?? null,
                'due_at' => filled($input['due_at'] ?? null) ? CarbonImmutable::parse($input['due_at']) : null,
                'proof' => ($input['proof'] ?? []) + ['photo' => true, 'receiver' => true, 'signature' => false],
            ]);
            $task->requested_by = $actor->getKey();
            $task->number = $this->nextNumber();
            $task->save();

            foreach ($stops as $i => $stop) {
                (new MessengerStop(['customer_id' => $stop['customer_id'] ?? null, 'seq' => $i + 1, 'name' => $stop['name'], 'address' => $stop['address'] ?? null, 'pic_name' => $stop['pic_name'] ?? null, 'pic_phone' => $stop['pic_phone'] ?? null, 'items' => $stop['items'] ?? null, 'note' => $stop['note'] ?? null]))->forceFill(['task_id' => $task->getKey()])->save();
            }

            return $task;
        });

        if ($assigneeId !== null) {
            return $this->assign->handle($task, $actor, $assigneeId);
        }

        $this->notifier->send(
            $this->notifier->approvers('messenger.approve', $task->branch_id), 'messenger_request', 'Permintaan pengantaran baru',
            $task->number.' · '.$task->title, '/messenger/'.$task->getKey(), $actor->getKey(),
        );

        return $task;
    }

    private function nextNumber(): string
    {
        $company = $this->context->current();
        $period = now()->format('Ym');
        $row = DB::table('messenger_sequences')->where('company_id', $company->getKey())->where('period', $period)->lockForUpdate()->first();

        if ($row) {
            $next = $row->last + 1;
            DB::table('messenger_sequences')->where('id', $row->id)->update(['last' => $next]);
        } else {
            $next = 1;
            DB::table('messenger_sequences')->insert(['company_id' => $company->getKey(), 'period' => $period, 'last' => 1]);
        }

        return sprintf('MSG/%s/%s/%04d', $company->code, $period, $next);
    }
}
