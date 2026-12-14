<?php

namespace App\Modules\Quotations\Actions;

use App\Models\User;
use App\Modules\Notifications\Support\Notifier;
use App\Modules\Quotations\Models\RateInquiry;
use App\Modules\Quotations\Support\QuotationRuleException;
use App\Support\Currency;
use App\Support\Enums\RateInquiryStatus;
use Illuminate\Support\Facades\DB;

final class AnswerRateInquiry
{
    public function __construct(private readonly Notifier $notifier) {}

    /**
     * @throws QuotationRuleException
     */
    public function handle(RateInquiry $inquiry, User $answerer, Currency $currency, int $cost, ?string $notes, ?string $validUntil): RateInquiry
    {
        if ($cost <= 0) {
            throw new QuotationRuleException('Isi harga lebih dari nol.', 'answer_cost');
        }

        $result = DB::transaction(function () use ($inquiry, $answerer, $currency, $cost, $notes, $validUntil): RateInquiry {
            $fresh = RateInquiry::query()->lockForUpdate()->findOrFail($inquiry->getKey());

            if ($fresh->status === RateInquiryStatus::Closed) {
                throw new QuotationRuleException('Permintaan harga ini sudah ditutup.');
            }

            $fresh->forceFill([
                'status' => RateInquiryStatus::Answered,
                'answered_by' => $answerer->getKey(),
                'answered_at' => now(),
                'currency' => $currency,
                'answer_cost' => $cost,
                'answer_notes' => $notes,
                'valid_until' => $validUntil,
            ])->save();

            return $fresh;
        });

        $this->notifier->send($result->requester()->first(), 'rate_answered', 'Harga dari pricing sudah masuk', $result->routeLabel().' · '.$currency->format($cost), '/rate-inquiries/'.$result->getKey(), $answerer->getKey());

        return $result;
    }
}
