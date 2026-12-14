<?php

namespace App\Modules\Messenger\Actions;

use App\Models\User;
use App\Modules\Messenger\Models\MessengerTask;
use App\Modules\Messenger\Support\MessengerRuleException;
use App\Modules\Notifications\Support\Notifier;

final class CancelMessengerTask
{
    public function __construct(private readonly Notifier $notifier) {}

    /**
     * @throws MessengerRuleException
     */
    public function handle(MessengerTask $task, User $actor, string $reason): MessengerTask
    {
        if (! $task->isOpen()) {
            throw new MessengerRuleException('Tugas ini sudah selesai atau dibatalkan.');
        }

        if (blank($reason)) {
            throw new MessengerRuleException('Tulis alasan pembatalan.', 'reason');
        }

        $task->forceFill(['status' => 'cancelled', 'cancel_reason' => mb_substr(trim($reason), 0, 250)])->save();

        $this->notifier->send([$task->assignee()->first(), $task->requester()->first()], 'messenger_progress', 'Tugas pengantaran dibatalkan', $task->number.' · '.$reason, '/messenger/'.$task->getKey(), $actor->getKey());

        return $task;
    }
}
