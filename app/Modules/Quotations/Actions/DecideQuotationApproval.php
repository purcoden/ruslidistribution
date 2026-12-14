<?php

namespace App\Modules\Quotations\Actions;

use App\Models\User;
use App\Modules\Notifications\Support\Notifier;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Support\QuotationRuleException;
use App\Support\Enums\QuotationStatus;
use Illuminate\Support\Facades\DB;

final class DecideQuotationApproval
{
    public function __construct(private readonly Notifier $notifier) {}

    /**
     * Menolak mengembalikan quotation ke draft beserta alasannya.
     *
     * @throws QuotationRuleException
     */
    public function handle(Quotation $quotation, User $approver, bool $approve, ?string $note): Quotation
    {
        if (! $approve && blank($note)) {
            throw new QuotationRuleException('Tulis alasan penolakan.', 'note');
        }

        $result = DB::transaction(function () use ($quotation, $approver, $approve, $note): Quotation {
            $fresh = Quotation::query()->lockForUpdate()->findOrFail($quotation->getKey());

            if ($fresh->status !== QuotationStatus::PendingApproval) {
                throw new QuotationRuleException('Quotation ini tidak sedang menunggu approval.');
            }

            $fresh->forceFill([
                'status' => $approve ? QuotationStatus::Approved : QuotationStatus::Draft,
                'approved_by' => $approver->getKey(),
                'approved_at' => now(),
                'approval_note' => $note,
            ])->save();

            return $fresh;
        });

        $this->notifier->send($result->owner()->first(), 'quotation_decision', $approve ? 'Quotation disetujui' : 'Quotation dikembalikan', $result->number.($note ? ' — '.$note : ''), '/quotations/'.$result->getKey(), $approver->getKey());

        return $result;
    }
}
