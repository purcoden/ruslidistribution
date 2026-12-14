<?php

namespace App\Modules\Pipeline\Actions;

use App\Models\User;
use App\Modules\Pipeline\Models\LostReason;
use App\Modules\Pipeline\Models\Opportunity;
use App\Modules\Pipeline\Models\StageHistory;
use App\Modules\Pipeline\Support\PipelineRuleException;
use App\Modules\Tasks\Models\Task;
use App\Support\Enums\CustomerStatus;
use App\Support\Enums\OpportunityStage;
use App\Support\Enums\TaskPriority;
use App\Support\Enums\TaskType;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya jalan memindahkan opportunity antar tahap.
 *
 * Aturan:
 * - Lead tanpa sales pemilik tidak boleh keluar dari New Lead (kecuali ditutup sebagai Lost).
 * - Closed Lost wajib alasan kalah.
 * - Field Visit Scheduled wajib tanggal kunjungan.
 * - Closed Won wajib nilai lebih dari nol, dan mengaktifkan customer.
 * - Quotation Sent membuat task follow-up otomatis.
 * - Opportunity yang sudah ditutup boleh dibuka kembali ke tahap terbuka.
 */
final class TransitionOpportunity
{
    /**
     * @param  array{lost_reason_id?: mixed, next_visit_at?: mixed, est_value_idr?: mixed, note?: ?string}  $input
     *
     * @throws PipelineRuleException
     */
    public function handle(Opportunity $opportunity, OpportunityStage $to, ?User $actor = null, array $input = []): Opportunity
    {
        $from = $opportunity->stage;

        if ($from === $to) {
            return $opportunity;
        }

        if (in_array($to->value, config('crm.pipeline.system_driven_stages', []), true)) {
            throw new PipelineRuleException("Tahap {$to->label()} diisi otomatis oleh sistem.");
        }

        if ($opportunity->owner_id === null && $to !== OpportunityStage::New && $to !== OpportunityStage::Lost) {
            throw new PipelineRuleException('Tugaskan lead ke sales dulu sebelum memindahkan tahap.');
        }

        $changes = $this->validate($opportunity, $to, $input);

        return DB::transaction(function () use ($opportunity, $to, $from, $actor, $input, $changes): Opportunity {
            $opportunity->forceFill($changes)->forceFill([
                'stage' => $to,
                'closed_at' => $to->isClosed() ? now() : null,
            ])->save();

            StageHistory::query()->create([
                'opportunity_id' => $opportunity->getKey(),
                'from_stage' => $from->value,
                'to_stage' => $to->value,
                'changed_by' => $actor?->getKey(),
                'note' => $input['note'] ?? null,
            ]);

            if ($to === OpportunityStage::Won) {
                $opportunity->customer()->first()->forceFill([
                    'status' => CustomerStatus::Active,
                    'last_order_on' => now()->toDateString(),
                ])->save();
            }

            if ($to === OpportunityStage::QuotationSent) {
                $this->scheduleQuotationFollowUp($opportunity);
            }

            return $opportunity;
        });
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function validate(Opportunity $opportunity, OpportunityStage $to, array $input): array
    {
        $changes = ['lost_reason_id' => null];

        if (isset($input['est_value_idr']) && is_numeric($input['est_value_idr'])) {
            $changes['est_value_idr'] = max(0, (int) $input['est_value_idr']);
        }

        if ($to === OpportunityStage::Lost) {
            $reasonId = $input['lost_reason_id'] ?? null;

            if (! $reasonId || ! LostReason::query()->whereKey($reasonId)->where('active', true)->exists()) {
                throw new PipelineRuleException('Pilih alasan kalah sebelum menutup sebagai Lost.', 'lost_reason_id');
            }

            $changes['lost_reason_id'] = (int) $reasonId;
        }

        if ($to === OpportunityStage::VisitScheduled) {
            $visitAt = $input['next_visit_at'] ?? $opportunity->next_visit_at;

            if (! $visitAt) {
                throw new PipelineRuleException('Isi tanggal kunjungan untuk tahap Field Visit Scheduled.', 'next_visit_at');
            }

            $changes['next_visit_at'] = CarbonImmutable::parse($visitAt);
        }

        if ($to === OpportunityStage::Won) {
            $value = $changes['est_value_idr'] ?? $opportunity->est_value_idr;

            if ($value <= 0) {
                throw new PipelineRuleException('Isi nilai deal lebih dari nol sebelum menutup sebagai Won.', 'est_value_idr');
            }
        }

        return $changes;
    }

    private function scheduleQuotationFollowUp(Opportunity $opportunity): void
    {
        $origin = 'rule:quotation_sent';

        $exists = Task::query()->open()
            ->where('opportunity_id', $opportunity->getKey())
            ->where('origin', $origin)
            ->exists();

        if ($exists) {
            return;
        }

        $task = new Task([
            'customer_id' => $opportunity->customer_id,
            'opportunity_id' => $opportunity->getKey(),
            'assignee_id' => $opportunity->owner_id,
            'type' => TaskType::Call,
            'title' => 'Follow-up quotation: '.$opportunity->customer->name,
            'due_at' => now()->addDays((int) config('crm.pipeline.quotation_followup_days', 3))->setTime(9, 0),
            'priority' => TaskPriority::Medium,
            'origin' => $origin,
        ]);
        $task->save();
    }
}
