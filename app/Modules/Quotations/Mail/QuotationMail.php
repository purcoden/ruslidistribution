<?php

namespace App\Modules\Quotations\Mail;

use App\Modules\Organization\Models\Company;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Support\QuotationPdf;
use App\Support\CompanyContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Email quotation dengan lampiran PDF. Hanya menyimpan id: PDF dibuat saat dikirim, dalam konteks perusahaan pemilik.
 */
class QuotationMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $companyId,
        public readonly int $quotationId,
        public readonly string $subjectLine,
        public readonly string $messageText,
        public readonly string $replyToEmail,
        public readonly string $replyToName,
    ) {}

    public function envelope(): Envelope
    {
        $company = Company::query()->findOrFail($this->companyId);

        return new Envelope(
            from: new Address(config('mail.from.address'), $company->name),
            replyTo: [new Address($this->replyToEmail, $this->replyToName)],
            subject: $this->subjectLine,
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.quotation', with: [
            'company' => Company::query()->findOrFail($this->companyId),
            'messageText' => $this->messageText,
            'senderName' => $this->replyToName,
        ]);
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        $context = app(CompanyContext::class);
        $pdf = app(QuotationPdf::class);

        [$bytes, $name] = $context->using($this->companyId, function () use ($pdf): array {
            $quotation = Quotation::query()->findOrFail($this->quotationId);

            return [$pdf->render($quotation), $pdf->filename($quotation)];
        });

        return [Attachment::fromData(fn () => $bytes, $name)->withMime('application/pdf')];
    }
}
