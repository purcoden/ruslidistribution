<?php

namespace App\Modules\Sales\Mail;

use App\Modules\Organization\Models\Company;
use App\Modules\Sales\Models\RefundRequest;
use App\Support\Mail\CompanyMail;
use Illuminate\Contracts\Queue\ShouldQueue;

/** Where a refund is: received, approved, declined or paid. */
class RefundMail extends CompanyMail implements ShouldQueue
{
    public function __construct(private readonly RefundRequest $request, private readonly string $status)
    {
        $this->afterCommit();
    }

    protected function company(): Company
    {
        return $this->request->loadMissing('company')->company;
    }

    protected function subjectLine(): string
    {
        return match ($this->status) {
            'approved' => "Your refund {$this->request->number} is approved",
            'declined' => "About your refund request {$this->request->number}",
            'refunded' => "We’ve refunded {$this->request->number}",
            default => "We’ve received your refund request {$this->request->number}",
        };
    }

    protected function heading(): string
    {
        return match ($this->status) {
            'approved' => 'Refund approved',
            'declined' => 'About your refund request',
            'refunded' => 'Refund complete',
            default => 'We’ve got your request',
        };
    }

    protected function template(): string
    {
        return 'refund';
    }

    protected function data(): array
    {
        $this->request->loadMissing(['customer', 'order', 'lines.invoiceLine']);

        return ['refund' => $this->request, 'status' => $this->status, 'name' => $this->request->customer?->contact_name ?: ($this->request->customer?->name ?? 'there'), 'orderUrl' => $this->shopLink("order/{$this->request->sales_order_id}")];
    }
}
