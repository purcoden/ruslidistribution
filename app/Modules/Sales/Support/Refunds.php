<?php

namespace App\Modules\Sales\Support;

use App\Models\User;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Activity\Support\Notifier;
use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Inventory\Models\Location;
use App\Modules\Inventory\Support\DocumentNumber;
use App\Modules\Inventory\Support\StockLedger;
use App\Modules\Organization\Models\Company;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\InvoiceLine;
use App\Modules\Sales\Models\Payment;
use App\Modules\Sales\Models\PaymentAllocation;
use App\Modules\Sales\Models\RefundRequest;
use App\Modules\Sales\Models\RefundRequestLine;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Support\Gateways\GatewayException;
use App\Support\Enums\ActivityEvent;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Money back for delivered goods. The shop decides which products customers may send back because they changed their
 * mind, for how long and on what conditions. That never limits claims for goods that are damaged, wrong or not as
 * described: Australian consumer law gives those rights whatever the shop's policy says.
 */
final class Refunds
{
    public function __construct(private readonly InvoiceService $invoices, private readonly ActivityLogger $logger, private readonly Notifier $notifier, private readonly OnlinePayments $online) {}

    /**
     * The shop's rules, as customers read them. Null: refunds aren't asked for online.
     *
     * @return array{days: int, conditions: list<string>, photo: bool}|null
     */
    public static function policy(Company $company): ?array
    {
        return $company->refunds_on ? ['days' => (int) $company->refund_days, 'conditions' => self::conditions($company), 'photo' => (bool) $company->refund_photo] : null;
    }

    /** @return list<string> */
    public static function conditions(Company $company): array
    {
        return array_values(array_filter(array_map(trim(...), preg_split('/\R/', (string) $company->refund_conditions) ?: [])));
    }

    /** Days to change one's mind about a product bought today; null: not possible. */
    public static function days(Company $company, bool $refundable): ?int
    {
        return $company->refunds_on && $refundable && $company->refund_days > 0 ? (int) $company->refund_days : null;
    }

    /**
     * The invoiced goods of an order that can still be refunded, by invoice line id. "mind" means sold with the right to
     * change one's mind, "until" that day (null: not delivered yet).
     *
     * @return Collection<int, array{line: InvoiceLine, left: float, each: float, mind: bool, until: ?CarbonInterface}>
     */
    public static function goods(SalesOrder $order): Collection
    {
        $order->loadMissing('lines');
        $invoices = Invoice::query()->where('sales_order_id', $order->id)->where('type', 'invoice')->with(['lines', 'deliveryNote'])->orderBy('id')->get();
        $ids = $invoices->flatMap(fn (Invoice $i) => $i->lines->modelKeys())->all();
        $credited = InvoiceLine::query()->whereIn('source_line_id', $ids)->groupBy('source_line_id')->selectRaw('source_line_id, sum(quantity) as qty')->pluck('qty', 'source_line_id');
        $asked = RefundRequestLine::query()->whereIn('invoice_line_id', $ids)->whereHas('request', fn ($q) => $q->whereIn('status', RefundRequest::OPEN))
            ->groupBy('invoice_line_id')->selectRaw('invoice_line_id, sum(quantity) as qty')->pluck('qty', 'invoice_line_id');

        $goods = collect();
        foreach ($invoices as $invoice) {
            $delivered = $invoice->deliveryNote ? $invoice->deliveryNote->delivered_at : $invoice->created_at;
            foreach ($invoice->lines->whereNotNull('variant_id')->sortBy('sort') as $line) {
                $left = round((float) $line->quantity - (float) ($credited[$line->id] ?? 0) - (float) ($asked[$line->id] ?? 0), 3);
                if ($left <= 0) {
                    continue;
                }
                $days = $order->lines->first(fn ($l) => $l->variant_id === $line->variant_id && $l->unit_name === $line->unit_name)?->refund_days;
                $goods[$line->id] = ['line' => $line, 'left' => $left, 'each' => (float) $line->total / (float) $line->quantity, 'mind' => $days !== null,
                    'until' => $days !== null && $delivered ? $delivered->copy()->addDays($days)->endOfDay() : null];
            }
        }

        return $goods;
    }

    /** @param  array{mind: bool, until: ?CarbonInterface}  $goods */
    public static function mayChangeMind(array $goods): bool
    {
        return $goods['mind'] && ($goods['until'] === null || $goods['until']->isFuture());
    }

    /**
     * @param  array<int, float|string>  $quantities  invoice line id => quantity
     * @param  list<string>  $photos  paths on the private disk
     * @param  User|null  $staff  who enters it for the customer; null: the customer, in the web store
     */
    public function ask(Company $company, SalesOrder $order, array $quantities, string $reason, ?string $details, array $photos = [], ?User $staff = null): RefundRequest
    {
        $request = DB::transaction(function () use ($company, $order, $quantities, $reason, $details, $photos, $staff) {
            $order = SalesOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $goods = self::goods($order);
            $lines = [];
            foreach (array_filter(array_map(fn ($q) => round((float) $q, 3), $quantities), fn ($q) => $q > 0) as $id => $quantity) {
                $item = $goods[$id] ?? null;
                if (! $item || $quantity > $item['left'] + 0.0005) {
                    throw ValidationException::withMessages(['quantities' => $item ? "{$item['line']->description}: only ".StockLedger::qty($item['left']).' can still be refunded.' : 'One of these items can’t be refunded any more. Refresh the page and try again.']);
                }
                if (! $staff && $reason === RefundRequest::CHANGED_MIND && ! self::mayChangeMind($item)) {
                    throw ValidationException::withMessages(['quantities' => "{$item['line']->description} can’t be sent back for a change of mind".($item['mind'] ? ' any more.' : '.')]);
                }
                $lines[] = ['invoice_line_id' => $id, 'quantity' => $quantity];
            }
            if ($lines === []) {
                throw ValidationException::withMessages(['quantities' => 'Choose at least one item.']);
            }

            $request = RefundRequest::query()->create([
                'company_id' => $company->id, 'number' => DocumentNumber::next($company, 'RF'), 'customer_id' => $order->customer_id, 'sales_order_id' => $order->id,
                'status' => $staff ? 'approved' : 'requested', 'reason' => $reason, 'details' => $details ?: null, 'photos' => $photos ?: null,
                'conditions' => ! $staff && $reason === RefundRequest::CHANGED_MIND ? implode("\n", self::conditions($company)) ?: null : null,
                'created_by' => $staff?->id, 'decided_by' => $staff?->id, 'decided_at' => $staff ? now() : null,
            ]);
            $request->lines()->createMany($lines);

            return $request;
        });

        $who = $order->loadMissing('customer')->customer?->name ?? 'a walk-in customer';
        $this->logger->log(ActivityEvent::RefundRequested, ($staff ? "Entered refund {$request->number} for {$who}" : "{$who} asked for refund {$request->number}")." on {$order->number}: {$request->reasonLabel()}.");
        if (! $staff) {
            $this->notifier->withPermission($company->id, 'invoices.create', 'Refund requested', "{$who} asked for a refund on {$order->number}: ".mb_strtolower($request->reasonLabel()).'.', 'order', route('sales.refunds.show', $request));
            CustomerMail::refund($company, $request);
        }

        return $request;
    }

    /** The customer changed their mind about asking. */
    public function withdraw(RefundRequest $request): void
    {
        $this->move($request, ['requested'], ['status' => 'cancelled']);
        $this->logger->log(ActivityEvent::RefundDecided, "{$request->customer?->name} withdrew refund {$request->number}.");
    }

    /** Yes, once the goods are back. */
    public function approve(Company $company, RefundRequest $request, ?string $note, User $user): void
    {
        $this->move($request, ['requested'], ['status' => 'approved', 'staff_note' => $note ?: null, 'decided_by' => $user->id, 'decided_at' => now()]);
        $this->logger->log(ActivityEvent::RefundDecided, "Approved refund {$request->number}, waiting for the goods.");
        CustomerMail::refund($company, $request);
    }

    public function decline(Company $company, RefundRequest $request, string $note, User $user): void
    {
        $this->move($request, RefundRequest::OPEN, ['status' => 'declined', 'staff_note' => $note, 'decided_by' => $user->id, 'decided_at' => now()]);
        $this->logger->log(ActivityEvent::RefundDecided, "Declined refund {$request->number}: {$note}");
        CustomerMail::refund($company, $request);
    }

    /**
     * Credits the goods and pays back what the customer has paid for them.
     *
     * @param  array<int, float|string>  $quantities  invoice line id => quantity; delivery lines too
     * @param  string  $method  a payment method, or "credit" to keep the money for the customer's next invoices
     * @return list<string> SKUs that have to be put back in stock by hand
     */
    public function pay(Company $company, RefundRequest $request, array $quantities, ?Location $restock, string $method, ?string $note, User $user): array
    {
        $skipped = DB::transaction(function () use ($company, $request, $quantities, $restock, $method, $note, $user) {
            $this->move($request, RefundRequest::OPEN, ['status' => 'refunded', 'method' => $method, 'staff_note' => $note ?: $request->staff_note, 'decided_by' => $user->id, 'decided_at' => now()]);
            $order = $request->order()->firstOrFail();
            $quantities = array_filter(array_map(floatval(...), $quantities), fn (float $q) => $q > 0);
            $lines = InvoiceLine::query()->whereKey(array_keys($quantities))->whereIn('invoice_id', Invoice::query()->select('id')->where('sales_order_id', $order->id)->where('type', 'invoice'))->get();
            if ($lines->isEmpty() || $lines->count() !== count($quantities)) {
                throw ValidationException::withMessages(['quantities' => 'Enter a quantity to refund on at least one line.']);
            }

            $credited = $paidBack = 0.0;
            $skipped = [];
            foreach ($lines->groupBy('invoice_id') as $invoiceId => $ofInvoice) {
                $invoice = Invoice::query()->findOrFail($invoiceId);
                $credit = $this->invoices->creditNote($company, $invoice, $ofInvoice->mapWithKeys(fn ($l) => [$l->id => $quantities[$l->id]])->all(), $restock, "Refund {$request->number}: {$request->reasonLabel()}", $user);
                array_push($skipped, ...$credit->not_restocked);
                Invoice::query()->whereKey($credit->id)->update(['refund_request_id' => $request->id]);
                $credited += (float) $credit->total;

                // An unpaid invoice just gets smaller. Only money that came in goes back out.
                $back = round(min((float) $credit->total, max(0, -$invoice->refresh()->balance())), 2);
                if ($back > 0) {
                    $paidBack += $back;
                    if ($method !== 'credit') {
                        $this->payOut($company, $request, $order, $invoice, $back, $method, $user);
                    }
                }
            }
            $request->update(['credited' => round($credited, 2), 'paid_back' => $method === 'credit' ? 0 : round($paidBack, 2)]);
            $this->returnPoints($order);

            return array_values(array_unique($skipped));
        });

        $this->logger->log(ActivityEvent::RefundPaid, "Refunded {$request->number}: ".Money::format($request->credited).' credited, '.Money::format($request->paid_back).' paid back'.((float) $request->paid_back > 0 ? ' by '.mb_strtolower((string) $request->methodLabel()) : '').'.');
        CustomerMail::refund($company, $request);

        return $skipped;
    }

    /**
     * How a refund on this order can be paid, key => label. What came in through Square or PayPal can go back the same way.
     *
     * @return array<string, string>
     */
    public static function methods(SalesOrder $order): array
    {
        $back = [];
        foreach (Payment::THROUGH_API as $provider => $label) {
            if (($left = OnlinePayments::refundableFor($order, $provider)) > 0) {
                $back[$provider] = "{$label}: sent back automatically, up to ".Money::format($left);
            }
        }

        return $back + Payment::MANUAL;
    }

    /** Money out is a payment below zero, so what the customer paid and what an invoice received stay right everywhere. */
    private function payOut(Company $company, RefundRequest $request, SalesOrder $order, Invoice $invoice, float $amount, string $method, User $user): void
    {
        $payment = Payment::query()->create([
            'company_id' => $company->id, 'number' => DocumentNumber::next($company, 'RC'), 'customer_id' => $order->customer_id, 'sales_order_id' => $order->channel === 'pos' ? null : $order->id,
            'paid_on' => today(), 'method' => $method, 'amount' => -$amount, 'reference' => $request->number, 'created_by' => $user->id,
        ]);
        PaymentAllocation::query()->create(['payment_id' => $payment->id, 'invoice_id' => $invoice->id, 'amount' => -$amount]);
        $invoice->decrement('amount_paid', $amount);
        // Last, so that a refund the provider turns down leaves nothing behind here.
        if (isset(Payment::THROUGH_API[$method])) {
            try {
                $this->online->refundOrder($order, $method, $amount, $request->number);
            } catch (GatewayException $e) {
                throw ValidationException::withMessages(['method' => $e->getMessage()]);
            }
        }
    }

    /** Points spent on goods that came back go back too. */
    private function returnPoints(SalesOrder $order): void
    {
        $profile = $order->points_used > 0 ? CustomerProfile::query()->where('company_id', $order->company_id)->where('customer_id', $order->customer_id)->first() : null;
        if (! $profile || (float) $order->points_discount <= 0) {
            return;
        }
        $off = (float) InvoiceLine::query()->whereIn('invoice_id', Invoice::query()->select('id')->where('sales_order_id', $order->id)->whereNotNull('refund_request_id'))->sum('points_discount');
        Points::settle($order, $profile, $order->points_used - (int) floor(round($order->points_used * min(1, $off / (float) $order->points_discount), 4)));
    }

    /**
     * @param  list<string>  $from
     * @param  array<string, mixed>  $changes
     */
    private function move(RefundRequest $request, array $from, array $changes): void
    {
        DB::transaction(function () use ($request, $from, $changes) {
            $locked = RefundRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, $from, true)) {
                throw ValidationException::withMessages(['refund' => "{$locked->number} is already ".mb_strtolower($locked->statusLabel()).'.']);
            }
            $request->fill($changes)->save();
        });
    }
}
