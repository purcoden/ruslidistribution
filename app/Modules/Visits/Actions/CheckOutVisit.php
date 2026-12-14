<?php

namespace App\Modules\Visits\Actions;

use App\Models\User;
use App\Modules\Notifications\Support\Notifier;
use App\Modules\Tasks\Models\Interaction;
use App\Modules\Tasks\Models\Task;
use App\Modules\Visits\Models\GpsLog;
use App\Modules\Visits\Models\Visit;
use App\Modules\Visits\Support\Geo;
use App\Modules\Visits\Support\IntegrityEvaluator;
use App\Modules\Visits\Support\OfflineTime;
use App\Modules\Visits\Support\VisitRuleException;
use App\Support\Enums\FlagRule;
use App\Support\Enums\InteractionKind;
use App\Support\Enums\TaskPriority;
use App\Support\Enums\TaskType;
use App\Support\Enums\VisitReview;
use App\Support\Enums\VisitStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Check-out wajib disertai laporan. Selesai kunjungan otomatis mencatat interaksi
 * dan membuat task follow-up (serta task quotation bila customer meminta).
 */
final class CheckOutVisit
{
    public function __construct(private readonly IntegrityEvaluator $integrity, private readonly Notifier $notifier) {}

    /**
     * @param  array{lat: float, lng: float, accuracy_m?: ?int, client_time?: mixed, device_id?: ?string, ip?: ?string, user_agent?: ?string}  $gps
     * @param  array{outcome: string, services?: ?array<int, string>, summary: string, obstacles?: ?string, needs_special_rate?: bool, wants_quotation?: bool, next_follow_up_on?: ?string}  $report
     *
     * @throws VisitRuleException
     */
    public function handle(Visit $visit, User $user, array $gps, array $report): Visit
    {
        if ((int) $visit->user_id !== (int) $user->getKey()) {
            throw new VisitRuleException('Kunjungan ini bukan milik Anda.');
        }

        $now = OfflineTime::resolve($gps);
        $visit->loadMissing('customer');
        $customer = $visit->customer;
        $accuracy = isset($gps['accuracy_m']) ? (int) round($gps['accuracy_m']) : null;

        $distance = $customer->lat !== null && $customer->lng !== null
            ? (int) round(Geo::distanceM($gps['lat'], $gps['lng'], (float) $customer->lat, (float) $customer->lng))
            : null;

        $result = DB::transaction(function () use ($visit, $user, $gps, $report, $now, $customer, $accuracy, $distance): Visit {
            $fresh = Visit::query()->lockForUpdate()->findOrFail($visit->getKey());

            if (! $fresh->canCheckOut()) {
                throw new VisitRuleException('Kunjungan ini belum check-in atau sudah selesai.');
            }

            (new GpsLog([
                'visit_id' => $fresh->getKey(),
                'user_id' => $user->getKey(),
                'kind' => 'out',
                'accepted' => true,
                'lat' => $gps['lat'],
                'lng' => $gps['lng'],
                'accuracy_m' => $accuracy,
                'distance_m' => $distance,
                'device_id' => $gps['device_id'] ?? null,
                'ip' => $gps['ip'] ?? null,
                'user_agent' => isset($gps['user_agent']) ? Str::limit($gps['user_agent'], 250, '') : null,
                'client_time' => filled($gps['client_time'] ?? null) ? CarbonImmutable::parse($gps['client_time']) : null,
                'server_time' => $now,
            ]))->save();

            $fresh->report()->create([
                'outcome' => $report['outcome'],
                'services' => $report['services'] ?? null,
                'summary' => $report['summary'],
                'obstacles' => $report['obstacles'] ?? null,
                'needs_special_rate' => (bool) ($report['needs_special_rate'] ?? false),
                'wants_quotation' => (bool) ($report['wants_quotation'] ?? false),
                'next_follow_up_on' => $report['next_follow_up_on'] ?? null,
            ]);

            $flags = $this->integrity->checkOut($fresh->checked_in_at, $now, $distance, $accuracy);

            if (OfflineTime::wasOffline($gps)) {
                $flags[] = ['rule' => FlagRule::OfflineSync, 'detail' => 'Check-out tercatat '.$now->setTimezone(config('app.timezone'))->format('d/m H:i').' di perangkat dan baru terkirim '.CarbonImmutable::now()->setTimezone(config('app.timezone'))->format('d/m H:i').'.'];
            }

            foreach ($flags as $flag) {
                $fresh->flags()->create(['rule' => $flag['rule'], 'detail' => $flag['detail']]);
            }

            $fresh->forceFill([
                'status' => VisitStatus::Done,
                'checked_out_at' => $now,
                'review' => $flags === [] ? $fresh->review : VisitReview::Pending,
            ])->save();

            $this->recordFollowUps($fresh, $customer->name, $report);

            return $fresh;
        });

        if ($result->review === VisitReview::Pending) {
            $this->notifier->send($this->notifier->approvers('visits.approve', $result->branch_id), 'visit_review', 'Kunjungan perlu direview', $user->name.' · '.$customer->name, '/visits/'.$result->getKey(), $user->getKey());
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function recordFollowUps(Visit $visit, string $customerName, array $report): void
    {
        (new Interaction([
            'customer_id' => $visit->customer_id,
            'opportunity_id' => $visit->opportunity_id,
            'user_id' => $visit->user_id,
            'kind' => InteractionKind::Meeting,
            'summary' => 'Kunjungan lapangan: '.$report['summary'],
            'occurred_at' => $visit->checked_in_at,
        ]))->save();

        $followUp = filled($report['next_follow_up_on'] ?? null)
            ? CarbonImmutable::parse($report['next_follow_up_on'])->setTime(9, 0)
            : now()->addDays((int) config('crm.visits.followup_days'))->setTime(9, 0);

        (new Task([
            'customer_id' => $visit->customer_id,
            'opportunity_id' => $visit->opportunity_id,
            'assignee_id' => $visit->user_id,
            'type' => TaskType::Call,
            'title' => 'Follow-up setelah kunjungan: '.$customerName,
            'due_at' => $followUp,
            'priority' => TaskPriority::Medium,
            'origin' => 'rule:visit_done',
        ]))->save();

        if (! empty($report['wants_quotation'])) {
            (new Task([
                'customer_id' => $visit->customer_id,
                'opportunity_id' => $visit->opportunity_id,
                'assignee_id' => $visit->user_id,
                'type' => TaskType::Document,
                'title' => 'Siapkan quotation: '.$customerName,
                'due_at' => now()->addDay()->setTime(9, 0),
                'priority' => TaskPriority::High,
                'origin' => 'rule:visit_quotation',
            ]))->save();
        }
    }
}
