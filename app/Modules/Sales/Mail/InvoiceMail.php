<?php

namespace App\Modules\Sales\Mail;

use App\Modules\Organization\Models\Company;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Support\InvoicePdf;
use App\Support\Mail\CompanyMail;
use App\Support\Mail\MailTotals;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Attachment;

class InvoiceMail extends CompanyMail implements ShouldQueue
{
    public function __construct(public readonly Invoice $invoice)
    {
        $this->afterCommit();
    }

    protected function company(): Company
    {
        return $this->invoice->loadMissing('company')->company;
    }

    protected function subjectLine(): string
    {
        return "Invoice {$this->invoice->number} from {$this->company()->name}";
    }

    protected function heading(): string
    {
        return $this->invoice->balance() > 0 ? 'Your invoice' : 'Your invoice, paid in full';
    }

    protected function template(): string
    {
        return 'invoice';
    }

    protected function data(): array
    {
        $invoice = $this->invoice->loadMissing(['customer', 'lines', 'order']);
        $company = $this->company();

        return MailTotals::for($company, $invoice->lines, 0, (float) $invoice->gst, (float) $invoice->total) + [
            'invoice' => $invoice, 'name' => $invoice->customer?->contact_name ?: $invoice->customer_name, 'balance' => max(0, $invoice->balance()),
            'bank' => $company->bankDetails(), 'cash' => $invoice->order?->payment_method === 'cod',
        ];
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        return [InvoicePdf::attachment($this->invoice)];
    }
}
