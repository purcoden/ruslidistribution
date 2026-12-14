<?php

namespace App\Modules\Visits\Actions;

use App\Models\User;
use App\Modules\Notifications\Support\Notifier;
use App\Modules\Visits\Models\LocationCorrection;
use App\Modules\Visits\Support\VisitRuleException;
use Illuminate\Support\Facades\DB;

final class DecideLocationCorrection
{
    public function __construct(private readonly Notifier $notifier) {}

    /**
     * @throws VisitRuleException
     */
    public function handle(LocationCorrection $correction, User $approver, bool $approve): LocationCorrection
    {
        $result = DB::transaction(function () use ($correction, $approver, $approve): LocationCorrection {
            $fresh = LocationCorrection::query()->lockForUpdate()->findOrFail($correction->getKey());

            if ($fresh->status !== 'pending') {
                throw new VisitRuleException('Pengajuan ini sudah diputuskan.');
            }

            $fresh->forceFill(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $approver->getKey(), 'decided_at' => now()])->save();

            if ($approve) {
                $fresh->customer->forceFill(['lat' => $fresh->lat, 'lng' => $fresh->lng])->save();
            }

            return $fresh;
        });

        $this->notifier->send($result->requester()->first(), 'location_decision', $approve ? 'Lokasi customer disetujui' : 'Lokasi customer ditolak', $result->customer()->first()->name, '/customers/'.$result->customer_id, $approver->getKey());

        return $result;
    }
}
