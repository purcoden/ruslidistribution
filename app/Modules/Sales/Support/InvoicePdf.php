<?php

namespace App\Modules\Sales\Support;

use App\Modules\Sales\Models\Invoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as Document;
use Illuminate\Mail\Attachment;

final class InvoicePdf
{
    public static function make(Invoice $invoice): Document
    {
        $invoice->loadMissing(['lines', 'customer', 'original', 'company']);

        return Pdf::loadView('sales.invoices.pdf', ['invoice' => $invoice, 'company' => $invoice->company])->setPaper('a4');
    }

    public static function name(Invoice $invoice): string
    {
        return ($invoice->isCreditNote() ? 'Credit note ' : 'Tax invoice ').$invoice->number.'.pdf';
    }

    public static function attachment(Invoice $invoice): Attachment
    {
        return Attachment::fromData(fn () => self::make($invoice)->output(), self::name($invoice))->withMime('application/pdf');
    }
}
