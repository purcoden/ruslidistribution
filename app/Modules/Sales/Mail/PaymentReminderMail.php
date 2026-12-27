<?php

namespace App\Modules\Sales\Mail;

use App\Modules\Organization\Models\Company;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Support\InvoicePdf;
use App\Support\Mail\CompanyMail;
use App\Support\Money;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Attachment;
use Illuminate\Support\Collection;

/**
 * One reminder for all of a customer's invoices that need it today.
 */
class PaymentReminderMail extends CompanyMail implements ShouldQueue
{
    private const MOST_PDFS = 5;

    /** @param  Collection<int, Invoice>  $invoices  of one customer and company */
    public function __construct(public readonly Collection $invoices)
    {
        $this->afterCommit();
    }

    protected function company(): Company
    {
        return $this->invoices->first()->loadMissing('company')->company;
    }

    private function overdue(): bool
    {
        return $this->invoices->contains(fn (Invoice $i) => $i->isOverdue());
    }

    protected function subjectLine(): string
    {
        $first = $this->invoices->first();
        $which = $this->invoices->count() === 1 ? "Invoice {$first->number}" : "{$this->invoices->count()} invoices from {$this->company()->name}";

        return $this->overdue()
            ? $which.($this->invoices->count() === 1 ? ' is' : ' are').' overdue'
            : $which.' '.($this->invoices->count() === 1 ? 'is' : 'are').' due soon';
    }

    protected function heading(): string
    {
        return $this->overdue() ? 'Payment overdue' : 'Payment due soon';
    }

    protected function template(): string
    {
        return 'reminder';
    }

    protected function data(): array
    {
        $first = $this->invoices->first()->loadMissing('customer');

        return [
            'invoices' => $this->invoices->sortBy('due_date')->values(), 'name' => $first->customer?->contact_name ?: $first->customer_name, 'overdue' => $this->overdue(),
            'owing' => Money::format(round($this->invoices->sum(fn (Invoice $i) => $i->balance()), 2)), 'bank' => $this->company()->bankDetails(),
        ];
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        return $this->invoices->take(self::MOST_PDFS)->map(fn (Invoice $i) => InvoicePdf::attachment($i))->values()->all();
    }
}
