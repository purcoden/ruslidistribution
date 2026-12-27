<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\OnlinePayment;
use App\Modules\Sales\Models\Payment;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Support\Gateways\GatewayException;
use App\Modules\Sales\Support\InvoiceService;
use App\Modules\Sales\Support\OnlinePayments;
use App\Modules\Sales\Support\Receivables;
use App\Support\CompanyContext;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PaymentController extends Controller
{
    public function __construct(private readonly CompanyContext $context, private readonly InvoiceService $service) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('invoices.view'), 403);

        return view('sales.payments.index', [
            'payments' => Payment::query()->forCurrentCompany()->with(['customer:id,name', 'allocations'])->latest('id')->paginate(25),
            'canCreate' => $request->user()->can('invoices.create'),
            'stranded' => OnlinePayment::query()->forCurrentCompany()->stranded()->with('order:id,number,status')->latest('id')->limit(50)->get(),
        ]);
    }

    /** Sends back a card or PayPal payment that has no sale to go with it. */
    public function sendBack(Request $request, OnlinePayment $onlinePayment, OnlinePayments $online): RedirectResponse
    {
        abort_unless($request->user()->can('invoices.create'), 403);
        try {
            $amount = $online->refundStranded($onlinePayment->abortUnlessInCurrentCompany(), $request->user());
        } catch (GatewayException $e) {
            throw ValidationException::withMessages(['payment' => $e->getMessage()]);
        }

        return to_route('sales.payments.index')->with('status', Money::format($amount).' is on its way back to the customer.');
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('invoices.create'), 403);
        $companyId = $this->context->id();

        // Paid before the invoice exists: the money is kept for this order.
        if ($request->integer('order')) {
            $order = SalesOrder::query()->with('customer:id,name')->findOrFail($request->integer('order'))->abortUnlessInCurrentCompany();
            abort_unless($order->isOpen() && $order->customer, 404);

            return view('sales.payments.form', ['order' => $order, 'customers' => collect(), 'customer' => $order->customer, 'open' => collect(), 'credit' => 0]);
        }

        // Customers who owe something, so the choice is short.
        $owing = Invoice::query()->forCurrentCompany()->open()->whereNotNull('customer_id')->distinct()->pluck('customer_id');
        $customers = Customer::query()->whereIn('id', $owing)->orderBy('name')->get(['id', 'name']);
        $customer = $request->integer('customer') ? Customer::query()->whereHas('profile', fn ($p) => $p->where('company_id', $companyId))->find($request->integer('customer')) : null;
        $profile = $customer ? CustomerProfile::query()->where('company_id', $companyId)->where('customer_id', $customer->id)->first() : null;

        if ($customer && ! $customers->contains('id', $customer->id)) {
            $customers->push($customer);
        }

        return view('sales.payments.form', [
            'order' => null,
            'customers' => $customers, 'customer' => $customer,
            'open' => $customer ? Invoice::query()->forCurrentCompany()->where('customer_id', $customer->id)->open()->orderBy('due_date')->orderBy('id')->get() : collect(),
            'credit' => $profile ? Receivables::unallocated($profile) : 0,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('invoices.create'), 403);
        $data = $request->validate([
            'customer_id' => ['required', 'integer'],
            'sales_order_id' => ['nullable', 'integer'],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'method' => ['required', Rule::in(array_keys(Payment::MANUAL))],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:99999999'],
            'reference' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:300'],
            'allocations' => ['nullable', 'array'], 'allocations.*' => ['nullable', 'numeric', 'decimal:0,2', 'min:0'],
        ], ['paid_on.before_or_equal' => 'The payment date can’t be in the future.', 'amount.gt' => 'Enter the amount received.']);

        $customer = Customer::query()->whereHas('profile', fn ($p) => $p->where('company_id', $this->context->id()))->findOrFail($data['customer_id']);
        $order = null;
        if ($data['sales_order_id'] ?? null) {
            $order = SalesOrder::query()->where('customer_id', $customer->id)->findOrFail($data['sales_order_id'])->abortUnlessInCurrentCompany();
            if (! $order->isOpen()) {
                throw ValidationException::withMessages(['amount' => "{$order->number} is {$order->statusLabel()}. Record the payment against its invoice."]);
            }
        }
        $given = $order ? collect() : collect($data['allocations'] ?? [])->filter(fn ($v) => $v !== null && $v !== '' && (float) $v > 0);
        $payment = $this->service->recordPayment($this->context->current(), $customer, $data, $given->isEmpty() ? null : $given->all(), $request->user(), $order);

        if ($order) {
            return to_route('sales.orders.show', $order)->with('status', "{$payment->number} recorded for {$order->number}.");
        }

        return to_route('sales.payments.index')->with('status', "{$payment->number} recorded".($payment->unallocated() > 0 ? '. $'.number_format($payment->unallocated(), 2).' is kept as credit.' : '.'));
    }
}
