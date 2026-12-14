<?php

namespace App\Modules\Quotations\Actions;

use App\Models\User;
use App\Modules\Pipeline\Actions\TransitionOpportunity;
use App\Modules\Pipeline\Support\PipelineRuleException;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Support\QuotationRuleException;
use App\Support\Enums\OpportunityStage;
use App\Support\Enums\QuotationStatus;
use Illuminate\Support\Facades\DB;

/**
 * Keputusan customer atas quotation terkirim. Diterima: opportunity menjadi Closed Won senilai quotation.
 */
final class DecideQuotation
{
    public function __construct(private readonly TransitionOpportunity $transition) {}

    /**
     * @throws QuotationRuleException
     */
    public function handle(Quotation $quotation, User $actor, bool $accepted, ?string $note): Quotation
    {
        if (! $accepted && blank($note)) {
            throw new QuotationRuleException('Tulis alasan penolakan customer.', 'note');
        }

        return DB::transaction(function () use ($quotation, $actor, $accepted, $note): Quotation {
            $fresh = Quotation::query()->lockForUpdate()->findOrFail($quotation->getKey());

            if ($fresh->status !== QuotationStatus::Sent) {
                throw new QuotationRuleException('Hanya quotation terkirim yang bisa diputuskan.');
            }

            $fresh->forceFill([
                'status' => $accepted ? QuotationStatus::Accepted : QuotationStatus::Rejected,
                'decided_at' => now(),
                'decision_note' => $note,
            ])->save();

            $opportunity = $accepted ? $fresh->opportunity()->first() : null;

            if ($opportunity && ! $opportunity->stage->isClosed()) {
                try {
                    $this->transition->handle($opportunity, OpportunityStage::Won, $actor, [
                        'est_value_idr' => $fresh->totalInIdr(),
                        'note' => 'Quotation '.$fresh->number.' diterima',
                    ]);
                } catch (PipelineRuleException $e) {
                    throw new QuotationRuleException($e->getMessage());
                }
            }

            return $fresh;
        });
    }
}
