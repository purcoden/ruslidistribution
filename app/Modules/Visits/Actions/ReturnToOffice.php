<?php

namespace App\Modules\Visits\Actions;

use App\Models\User;
use App\Modules\Visits\Models\Visit;
use App\Modules\Visits\Support\OfflineTime;
use App\Modules\Visits\Support\VisitRuleException;
use App\Support\Enums\VisitStatus;
use Illuminate\Support\Facades\DB;

/** Checkpoint "kembali ke kantor" setelah check-out kunjungan. Sekali saja; mengirim ulang tidak mengubah apa pun. */
final class ReturnToOffice
{
    /**
     * @param  array{lat: float, lng: float, accuracy_m?: ?int, occurred_at?: mixed, offline?: bool}  $gps
     * @return array{visit: Visit, duplicate: bool}
     *
     * @throws VisitRuleException
     */
    public function handle(Visit $visit, User $user, array $gps): array
    {
        if ((int) $visit->user_id !== (int) $user->getKey()) {
            throw new VisitRuleException('Kunjungan ini bukan milik Anda.');
        }

        return DB::transaction(function () use ($visit, $gps): array {
            $fresh = Visit::query()->lockForUpdate()->findOrFail($visit->getKey());

            if ($fresh->returned_office_at !== null) {
                return ['visit' => $fresh, 'duplicate' => true];
            }

            if ($fresh->status !== VisitStatus::Done || $fresh->checked_out_at === null) {
                throw new VisitRuleException('Check-out kunjungan dulu, baru catat kembali ke kantor.');
            }

            $at = OfflineTime::resolve($gps);

            if ($at->lt($fresh->checked_out_at)) {
                $at = $fresh->checked_out_at;
            }

            $fresh->forceFill([
                'returned_office_at' => $at, 'return_lat' => $gps['lat'], 'return_lng' => $gps['lng'],
                'return_accuracy_m' => isset($gps['accuracy_m']) ? (int) round($gps['accuracy_m']) : null,
            ])->save();

            return ['visit' => $fresh, 'duplicate' => false];
        });
    }
}
