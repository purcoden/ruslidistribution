<?php

namespace App\Modules\Campaigns\Mail;

use App\Modules\Organization\Models\Company;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/**
 * Email blast: isi dari sales dibungkus tata letak berkop perusahaan, dengan tautan berhenti
 * berlangganan (juga sebagai header List-Unsubscribe satu-klik) dan piksel pelacak buka.
 */
class CampaignMail extends Mailable
{
    public function __construct(
        public readonly Company $company,
        public readonly string $subjectLine,
        public readonly string $bodyHtml,
        public readonly string $senderName,
        public readonly string $replyToEmail,
        public readonly ?string $unsubscribeUrl,
        public readonly ?string $oneClickUrl,
        public readonly ?string $pixelUrl,
        public readonly string $preheader = '',
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address(config('mail.from.address'), $this->company->name),
            replyTo: [new Address($this->replyToEmail, $this->senderName)],
            subject: $this->subjectLine,
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.campaign');
    }

    public function headers(): Headers
    {
        if ($this->oneClickUrl === null) {
            return new Headers;
        }

        return new Headers(text: [
            'List-Unsubscribe' => '<'.$this->oneClickUrl.'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }
}
