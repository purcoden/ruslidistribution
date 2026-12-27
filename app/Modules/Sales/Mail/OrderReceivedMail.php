<?php

namespace App\Modules\Sales\Mail;

use App\Modules\Organization\Models\Company;
use App\Modules\Sales\Models\PaymentGateway;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Support\OnlinePayments;
use App\Modules\Sales\Support\SalesOrderService;
use App\Modules\Store\Support\Shop;
use App\Support\Mail\CompanyMail;
use App\Support\Mail\MailTotals;
use Illuminate\Contracts\Queue\ShouldQueue;

class OrderReceivedMail extends CompanyMail implements ShouldQueue
{
    public function __construct(public readonly SalesOrder $order)
    {
        $this->afterCommit();
    }

    protected function company(): Company
    {
        return $this->order->loadMissing('company')->company;
    }

    protected function subjectLine(): string
    {
        return "We’ve received your order {$this->order->number}";
    }

    protected function heading(): string
    {
        return 'Thank you for your order';
    }

    protected function template(): string
    {
        return 'order';
    }

    protected function data(): array
    {
        $order = $this->order->loadMissing(['customer', 'lines', 'destinations', 'payments.allocations', 'invoices']);
        $company = $this->company();
        $upfront = in_array($order->payment_method, ['pay_now', 'prepaid', 'bank_transfer', 'payid', ...array_keys(PaymentGateway::PROVIDERS)], true);

        return MailTotals::for($company, $order->lines, (float) $order->delivery_fee + ($company->prices_include_gst ? (float) $order->delivery_gst : 0), (float) $order->gst, (float) $order->total) + [
            'order' => $order, 'name' => $order->customer?->contact_name ?: $order->customer?->name,
            'payment' => $order->payment_method ? SalesOrderService::PAYMENT_METHODS[$order->payment_method] : $order->payment_term_name,
            'toPay' => $upfront ? $order->outstanding() : 0.0, 'bank' => $company->bankDetails(),
            'payOptions' => $order->id && isset(PaymentGateway::PROVIDERS[$order->payment_method]) ? OnlinePayments::options($company, $order) : [],
            // A guest has no account to see it in.
            'ordersUrl' => $order->customer?->isGuest() ? null : $this->shopLink(Shop::isRetail(Shop::forCompany($company->code)) ? 'account/orders' : 'orders'),
        ];
    }
}
