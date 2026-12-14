<?php

namespace App\Modules\Visits\Actions;

use App\Models\User;
use App\Modules\Notifications\Support\Notifier;
use App\Modules\Visits\Models\Visit;
use App\Modules\Visits\Support\VisitRuleException;
use App\Support\Enums\VisitReview;
use Illuminate\Support\Facades\DB;

final class AnswerVisitClarification
{
    public function __construct(private readonly Notifier $notifier) {}

    /**
     * @throws VisitRuleException
     */
    public function handle(Visit $visit, User $sales, string $reply): Visit
    {
        $reply = trim($reply);

        if ($reply === '') {
            throw new VisitRuleException('Tulis penjelasan Anda.', 'reply');
        }

        $result = DB::transaction(function () use ($visit, $reply): Visit {
            $fresh = Visit::query()->lockForUpdate()->findOrFail($visit->getKey());

            if ($fresh->clarification_at === null || $fresh->clarification_replied_at !== null || $fresh->review !== VisitReview::Pending) {
                throw new VisitRuleException('Tidak ada permintaan klarifikasi yang menunggu jawaban.');
            }

            $fresh->forceFill(['clarification_reply' => $reply, 'clarification_replied_at' => now()])->save();

            return $fresh;
        });

        $asker = User::query()->find($result->clarification_by);
        $this->notifier->send($asker, 'visit_clarification_answered', 'Sales menjawab klarifikasi', $result->customer()->first()->name.' — '.$reply, '/visits/'.$result->getKey(), $sales->getKey());

        return $result;
    }
}
