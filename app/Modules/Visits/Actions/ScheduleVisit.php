<?php

namespace App\Modules\Visits\Actions;

use App\Models\User;
use App\Modules\Customers\Models\Customer;
use App\Modules\Notifications\Support\Notifier;
use App\Modules\Organization\Support\Access;
use App\Modules\Organization\Support\AccessLevel;
use App\Modules\Pipeline\Actions\TransitionOpportunity;
use App\Modules\Pipeline\Models\Opportunity;
use App\Modules\Visits\Models\Visit;
use App\Modules\Visits\Support\VisitRuleException;
use App\Support\Enums\OpportunityStage;
use App\Support\Enums\VisitApproval;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Menjadwalkan kunjungan. Jadwal sales (level Own) menunggu persetujuan supervisor/manager;
 * jadwal yang dibuat supervisor ke atas langsung disetujui.
 */
final class ScheduleVisit
{
    public function __construct(private readonly Access $access, private readonly TransitionOpportunity $transition, private readonly Notifier $notifier) {}

    /**
     * @param  array{scheduled_at: mixed, purpose: string, user_id?: mixed, opportunity_id?: mixed}  $input
     *
     * @throws VisitRuleException
     */
    public function handle(User $actor, Customer $customer, array $input): Visit
    {
        $own = $this->access->levelFor($actor) === AccessLevel::Own;
        $scheduledAt = CarbonImmutable::parse($input['scheduled_at']);

        $assigneeId = $own ? $actor->getKey() : (int) ($input['user_id'] ?? $actor->getKey());

        $opportunity = null;
        if (filled($input['opportunity_id'] ?? null)) {
            $opportunity = Opportunity::query()->find($input['opportunity_id']);

            if (! $opportunity || (int) $opportunity->customer_id !== (int) $customer->getKey()) {
                throw new VisitRuleException('Opportunity tidak cocok dengan customer ini.', 'opportunity_id');
            }
        }

        $visit = DB::transaction(function () use ($actor, $customer, $input, $own, $scheduledAt, $assigneeId, $opportunity): Visit {
            $visit = new Visit([
                'branch_id' => $customer->branch_id,
                'customer_id' => $customer->getKey(),
                'opportunity_id' => $opportunity?->getKey(),
                'user_id' => $assigneeId,
                'created_by' => $actor->getKey(),
                'scheduled_at' => $scheduledAt,
                'purpose' => $input['purpose'],
            ]);

            if (! $own) {
                $visit->forceFill([
                    'approval' => VisitApproval::Approved,
                    'approved_by' => $actor->getKey(),
                    'approved_at' => now(),
                ]);
            }

            $visit->save();

            if ($opportunity && ! $opportunity->stage->isClosed()) {
                $this->moveOpportunity($opportunity, $scheduledAt, $actor);
            }

            return $visit;
        });

        if ($own) {
            $this->notifier->send(
                $this->notifier->approvers('visits.approve', $visit->branch_id), 'visit_approval',
                'Jadwal kunjungan menunggu persetujuan', $actor->name.' · '.$customer->name.' · '.$scheduledAt->translatedFormat('j M H.i'), '/visits/'.$visit->getKey(), $actor->getKey(),
            );
        }

        return $visit;
    }

    private function moveOpportunity(Opportunity $opportunity, CarbonImmutable $scheduledAt, User $actor): void
    {
        if ($opportunity->stage === OpportunityStage::VisitScheduled) {
            $opportunity->forceFill(['next_visit_at' => $scheduledAt])->save();

            return;
        }

        // Hanya New/Contacted yang otomatis maju; tahap lebih lanjut dibiarkan, dan lead tanpa owner tetap di inbox.
        if (in_array($opportunity->stage, [OpportunityStage::New, OpportunityStage::Contacted], true) && $opportunity->owner_id !== null) {
            $this->transition->handle($opportunity, OpportunityStage::VisitScheduled, $actor, ['next_visit_at' => $scheduledAt]);
        }
    }
}
