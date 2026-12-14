<?php

namespace App\Modules\Quotations\Actions;

use App\Models\User;
use App\Modules\Quotations\Mail\QuotationMail;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Support\QuotationRuleException;
use App\Modules\Tasks\Models\Interaction;
use App\Support\CompanyContext;
use App\Support\Enums\InteractionKind;
use App\Support\Enums\QuotationStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Mengirim quotation yang sudah disetujui lewat email beserta PDF-nya. Bila masih berstatus Disetujui,
 * quotation otomatis ditandai Terkirim (opportunity maju dan task follow-up dibuat).
 */
final class SendQuotationEmail
{
    public function __construct(private readonly SendQuotation $send, private readonly CompanyContext $context) {}

    /**
     * @param  list<string>  $to
     * @param  list<string>  $cc
     *
     * @throws QuotationRuleException
     */
    public function handle(Quotation $quotation, User $actor, array $to, array $cc, string $subject, string $message): Quotation
    {
        if (! in_array($quotation->status, [QuotationStatus::Approved, QuotationStatus::Sent], true)) {
            throw new QuotationRuleException('Hanya quotation yang sudah disetujui yang bisa dikirim lewat email.');
        }

        $quotation = DB::transaction(function () use ($quotation, $actor, $to): Quotation {
            $current = $quotation->status === QuotationStatus::Approved ? $this->send->handle($quotation, $actor) : $quotation;

            (new Interaction([
                'customer_id' => $current->customer_id,
                'opportunity_id' => $current->opportunity_id,
                'user_id' => $actor->getKey(),
                'kind' => InteractionKind::Email,
                'direction' => 'out',
                'summary' => 'Quotation '.$current->number.' dikirim ke '.implode(', ', $to),
                'occurred_at' => now(),
            ]))->save();

            return $current;
        });

        $mail = new QuotationMail($this->context->id(), $quotation->getKey(), $subject, $message, $actor->email, $actor->name);
        $pending = Mail::to($to);

        if ($cc !== []) {
            $pending->cc($cc);
        }

        $pending->queue($mail);

        return $quotation;
    }
}
