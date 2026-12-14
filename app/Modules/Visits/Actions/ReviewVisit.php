<?php

namespace App\Modules\Visits\Actions;

use App\Models\User;
use App\Modules\Visits\Models\Visit;
use App\Modules\Visits\Support\VisitRuleException;
use App\Support\Enums\VisitReview;
use Illuminate\Support\Facades\DB;

final class ReviewVisit
{
    /**
     * @throws VisitRuleException
     */
    public function handle(Visit $visit, User $reviewer, bool $validate, ?string $note = null): Visit
    {
        if (! $validate && blank($note)) {
            throw new VisitRuleException('Tulis alasan penolakan.', 'note');
        }

        return DB::transaction(function () use ($visit, $reviewer, $validate, $note): Visit {
            $fresh = Visit::query()->lockForUpdate()->findOrFail($visit->getKey());

            if ($fresh->review !== VisitReview::Pending) {
                throw new VisitRuleException('Kunjungan ini tidak sedang menunggu review.');
            }

            $fresh->forceFill([
                'review' => $validate ? VisitReview::Validated : VisitReview::Rejected,
                'reviewed_by' => $reviewer->getKey(),
                'reviewed_at' => now(),
                'review_note' => $note,
            ])->save();

            return $fresh;
        });
    }
}
