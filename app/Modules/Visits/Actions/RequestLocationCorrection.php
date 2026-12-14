<?php

namespace App\Modules\Visits\Actions;

use App\Models\User;
use App\Modules\Customers\Models\Customer;
use App\Modules\Notifications\Support\Notifier;
use App\Modules\Visits\Models\LocationCorrection;
use App\Modules\Visits\Support\VisitRuleException;

final class RequestLocationCorrection
{
    public function __construct(private readonly Notifier $notifier) {}

    /**
     * @throws VisitRuleException
     */
    public function handle(Customer $customer, User $requester, float $lat, float $lng, ?string $note): LocationCorrection
    {
        $pending = LocationCorrection::query()->where('customer_id', $customer->getKey())->where('status', 'pending')->exists();

        if ($pending) {
            throw new VisitRuleException('Sudah ada pengajuan lokasi yang menunggu persetujuan untuk customer ini.');
        }

        $correction = new LocationCorrection(['customer_id' => $customer->getKey(), 'requested_by' => $requester->getKey(), 'lat' => $lat, 'lng' => $lng, 'note' => $note]);
        $correction->save();

        $this->notifier->send($this->notifier->approvers('visits.approve', $customer->branch_id), 'location_request', 'Pengajuan lokasi customer', $requester->name.' · '.$customer->name, '/location-corrections', $requester->getKey());

        return $correction;
    }
}
