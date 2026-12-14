<?php

namespace App\Modules\Messenger\Actions;

use App\Models\User;
use App\Modules\Messenger\Models\MessengerTask;
use App\Modules\Messenger\Support\MessengerRuleException;
use App\Modules\Notifications\Support\Notifier;
use App\Modules\Organization\Models\CompanyUser;
use App\Support\CompanyContext;
use Illuminate\Support\Collection;

final class AssignMessengerTask
{
    public function __construct(private readonly CompanyContext $context, private readonly Notifier $notifier) {}

    /**
     * Messenger yang valid: anggota aktif perusahaan ini dengan izin menjalankan tugas pengantaran (termasuk Leader Messenger).
     *
     * @return Collection<int, User>
     */
    public function candidates(?int $branchId = null): Collection
    {
        return CompanyUser::query()->where('company_id', $this->context->id())->where('active', true)->with('user')->get()
            ->filter(fn (CompanyUser $m) => $m->user && $m->user->active)
            ->map(function (CompanyUser $m) {
                $m->user->unsetRelation('roles')->unsetRelation('permissions');

                // Messenger murni, atau Leader Messenger (boleh menugaskan dirinya sendiri). Role lain yang bisa menugaskan tidak ikut.
                return $m->user->can('messenger.update') && (! $m->user->can('messenger.approve') || $m->user->hasRole('custom_leader_messenger')) ? $m : null;
            })->filter()
            ->sortBy(fn (CompanyUser $m) => [$branchId !== null && (int) $m->branch_id === $branchId ? 0 : 1, mb_strtolower($m->user->name)])
            ->map(fn (CompanyUser $m) => $m->user)->values();
    }

    /**
     * @throws MessengerRuleException
     */
    public function handle(MessengerTask $task, User $actor, int $assigneeId): MessengerTask
    {
        if (! in_array($task->status, ['requested', 'assigned'], true) || $task->started_at !== null) {
            throw new MessengerRuleException('Tugas yang sudah berjalan atau selesai tidak bisa dialihkan.');
        }

        $assignee = $this->candidates()->firstWhere('id', $assigneeId);

        if ($assignee === null) {
            throw new MessengerRuleException('Pilih messenger yang aktif di perusahaan ini.', 'assignee_id');
        }

        $task->forceFill(['assignee_id' => $assignee->getKey(), 'assigned_by' => $actor->getKey(), 'assigned_at' => now(), 'status' => 'assigned'])->save();

        $this->notifier->send($assignee, 'messenger_assigned', 'Tugas pengantaran baru', $task->number.' · '.$task->title.($task->due_at ? ' · '.$task->due_at->translatedFormat('j M H.i') : ''), '/messenger/my', $actor->getKey());

        return $task;
    }
}
