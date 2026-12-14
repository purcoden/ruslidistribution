<?php

namespace App\Modules\Visits\Actions;

use App\Models\User;
use App\Modules\Notifications\Support\Notifier;
use App\Modules\Visits\Models\Visit;
use App\Modules\Visits\Support\VisitRuleException;
use App\Support\Enums\VisitReview;
use Illuminate\Support\Facades\DB;

/**
 * Supervisor meminta penjelasan sales atas temuan integritas tanpa memutuskan review:
 * kunjungan tetap menunggu review, jawaban sales jadi bahan keputusan.
 */
final class RequestVisitClarification
{
    public function __construct(private readonly Notifier $notifier) {}

    /**
     * @throws VisitRuleException
     */
    public function handle(Visit $visit, User $reviewer, string $note): Visit
    {
        $note = trim($note);

        if ($note === '') {
            throw new VisitRuleException('Tulis hal yang perlu dijelaskan sales.', 'note');
        }

        $result = DB::transaction(function () use ($visit, $reviewer, $note): Visit {
            $fresh = Visit::query()->lockForUpdate()->findOrFail($visit->getKey());

            if ($fresh->review !== VisitReview::Pending) {
                throw new VisitRuleException('Kunjungan ini tidak sedang menunggu review.');
            }

            $fresh->forceFill([
                'clarification_note' => $note, 'clarification_by' => $reviewer->getKey(), 'clarification_at' => now(),
                'clarification_reply' => null, 'clarification_replied_at' => null,
            ])->save();

            return $fresh;
        });

        $this->notifier->send($result->user()->first(), 'visit_clarification', 'Klarifikasi kunjungan diminta', $result->customer()->first()->name.' — '.$note, '/visits/'.$result->getKey(), $reviewer->getKey());

        return $result;
    }
}
