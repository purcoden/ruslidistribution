<?php

namespace App\Modules\Quotations\Actions;

use App\Models\User;
use App\Modules\Notifications\Support\Notifier;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Support\QuotationRuleException;
use App\Support\CompanyContext;
use App\Support\Enums\QuotationStatus;
use Illuminate\Support\Facades\DB;

/**
 * Margin di bawah batas perusahaan wajib disetujui Manager/Admin; selain itu langsung disetujui.
 */
final class SubmitQuotation
{
    public function __construct(private readonly CompanyContext $context, private readonly Notifier $notifier) {}

    /**
     * @throws QuotationRuleException
     */
    public function handle(Quotation $quotation, User $actor): Quotation
    {
        $result = DB::transaction(function () use ($quotation): Quotation {
            $fresh = Quotation::query()->lockForUpdate()->findOrFail($quotation->getKey());

            if (! $fresh->isEditable()) {
                throw new QuotationRuleException('Quotation ini sudah diajukan.');
            }

            if ($fresh->items()->doesntExist() || $fresh->total <= 0) {
                throw new QuotationRuleException('Isi minimal satu item dengan nilai lebih dari nol.');
            }

            if ($fresh->valid_until->endOfDay()->isPast()) {
                throw new QuotationRuleException('Tanggal berlaku sudah lewat. Perbarui dulu.', 'valid_until');
            }

            $minMargin = (float) $this->context->current()->min_margin_pct;

            if ($fresh->margin_pct < $minMargin) {
                $fresh->forceFill(['status' => QuotationStatus::PendingApproval, 'approval_note' => null])->save();
            } else {
                $fresh->forceFill(['status' => QuotationStatus::Approved, 'approved_at' => now(), 'approval_note' => 'Otomatis: margin memenuhi batas.'])->save();
            }

            return $fresh;
        });

        if ($result->status === QuotationStatus::PendingApproval) {
            $this->notifier->send($this->notifier->approvers('quotations.approve', $result->branch_id), 'quotation_approval', 'Quotation menunggu approval', $result->number.' · margin '.$result->margin_pct.'%', '/quotations/'.$result->getKey(), $actor->getKey());
        }

        return $result;
    }
}
