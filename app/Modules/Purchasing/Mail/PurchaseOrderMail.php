<?php

namespace App\Modules\Purchasing\Mail;

use App\Modules\Purchasing\Models\PurchaseOrder;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class PurchaseOrderMail extends Mailable
{
    use Queueable;

    public function __construct(public readonly PurchaseOrder $order, private readonly string $pdf, public readonly ?string $note = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Purchase order {$this->order->number} from {$this->order->company->name}",
            replyTo: array_filter([$this->order->creator?->email]),
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.purchase-order');
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        return [Attachment::fromData(fn () => $this->pdf, "{$this->order->number}.pdf")->withMime('application/pdf')];
    }
}
