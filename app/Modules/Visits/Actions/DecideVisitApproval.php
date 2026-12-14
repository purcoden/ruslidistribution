<?php

namespace App\Modules\Visits\Actions;

use App\Models\User;
use App\Modules\Notifications\Support\Notifier;
use App\Modules\Visits\Models\Visit;
use App\Modules\Visits\Support\VisitRuleException;
use App\Support\Enums\VisitApproval;
use App\Support\Enums\VisitStatus;
use Illuminate\Support\Facades\DB;

final class DecideVisitApproval
{
    public function __construct(private readonly Notifier $notifier) {}

    /**
     * @throws VisitRuleException
     */
    public function handle(Visit $visit, User $approver, bool $approve, ?string $note = null): Visit
    {
        if (! $approve && blank($note)) {
            throw new VisitRuleException('Tulis alasan penolakan.', 'note');
        }

        $result = DB::transaction(function () use ($visit, $approver, $approve, $note): Visit {
            $fresh = Visit::query()->lockForUpdate()->findOrFail($visit->getKey());

            if ($fresh->approval !== VisitApproval::Pending) {
                throw new VisitRuleException('Jadwal ini sudah diputuskan.');
            }

            $fresh->forceFill([
                'approval' => $approve ? VisitApproval::Approved : VisitApproval::Rejected,
                'approved_by' => $approver->getKey(),
                'approved_at' => now(),
                'approval_note' => $note,
                'status' => $approve ? $fresh->status : VisitStatus::Cancelled,
            ])->save();

            return $fresh;
        });

        $this->notifier->send(
            $result->user()->first(), 'visit_decision', $approve ? 'Jadwal kunjungan disetujui' : 'Jadwal kunjungan ditolak',
            $result->customer()->first()->name.($note ? ' — '.$note : ''), '/visits/'.$result->getKey(), $approver->getKey(),
        );

        return $result;
    }
}
