<?php

namespace App\Modules\Quotations\Actions;

use App\Models\User;
use App\Modules\Pipeline\Actions\TransitionOpportunity;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Support\QuotationRuleException;
use App\Modules\Tasks\Models\Task;
use App\Support\Enums\OpportunityStage;
use App\Support\Enums\QuotationStatus;
use App\Support\Enums\TaskPriority;
use App\Support\Enums\TaskType;
use Illuminate\Support\Facades\DB;

/**
 * Menandai quotation terkirim. Opportunity New/Contacted/Visit Scheduled maju ke Quotation Sent
 * (yang membuat task follow-up); tanpa opportunity, task follow-up dibuat langsung.
 */
final class SendQuotation
{
    public function __construct(private readonly TransitionOpportunity $transition) {}

    /**
     * @throws QuotationRuleException
     */
    public function handle(Quotation $quotation, User $actor): Quotation
    {
        return DB::transaction(function () use ($quotation, $actor): Quotation {
            $fresh = Quotation::query()->lockForUpdate()->findOrFail($quotation->getKey());

            if ($fresh->status !== QuotationStatus::Approved) {
                throw new QuotationRuleException('Hanya quotation yang sudah disetujui yang bisa dikirim.');
            }

            if ($fresh->isExpired()) {
                throw new QuotationRuleException('Quotation sudah melewati tanggal berlaku. Buat penawaran baru.');
            }

            $fresh->forceFill(['status' => QuotationStatus::Sent, 'sent_at' => now()])->save();

            // Revisi yang terkirim menggantikan versi sebelumnya yang masih aktif.
            if ($fresh->parent_id !== null) {
                Quotation::query()
                    ->where(fn ($q) => $q->where('id', $fresh->parent_id)->orWhere('parent_id', $fresh->parent_id))
                    ->where('id', '!=', $fresh->getKey())
                    ->whereIn('status', [QuotationStatus::Approved->value, QuotationStatus::Sent->value])
                    ->update(['status' => QuotationStatus::Superseded->value]);
            }

            $opportunity = $fresh->opportunity()->first();

            if ($opportunity === null) {
                $this->followUp($fresh);
            } elseif (in_array($opportunity->stage, [OpportunityStage::New, OpportunityStage::Contacted, OpportunityStage::VisitScheduled], true) && $opportunity->owner_id !== null) {
                $this->transition->handle($opportunity, OpportunityStage::QuotationSent, $actor, ['note' => 'Quotation '.$fresh->number]);
            }

            return $fresh;
        });
    }

    private function followUp(Quotation $quotation): void
    {
        $customer = $quotation->customer()->first();

        (new Task([
            'customer_id' => $quotation->customer_id,
            'assignee_id' => $quotation->owner_id,
            'type' => TaskType::Call,
            'title' => 'Follow-up quotation '.$quotation->number.': '.$customer->name,
            'due_at' => now()->addDays((int) config('crm.pipeline.quotation_followup_days', 3))->setTime(9, 0),
            'priority' => TaskPriority::Medium,
            'origin' => 'rule:quotation_sent',
        ]))->save();
    }
}
