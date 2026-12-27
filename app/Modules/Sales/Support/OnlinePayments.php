<?php

namespace App\Modules\Sales\Support;

use App\Models\User;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Activity\Support\Notifier;
use App\Modules\Inventory\Support\DocumentNumber;
use App\Modules\Organization\Models\Company;
use App\Modules\Sales\Models\OnlinePayment;
use App\Modules\Sales\Models\Payment;
use App\Modules\Sales\Models\PaymentGateway;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Support\Gateways\Gateway;
use App\Modules\Sales\Support\Gateways\GatewayException;
use App\Modules\Sales\Support\Gateways\GatewayStatus;
use App\Modules\Sales\Support\Gateways\PayPal;
use App\Modules\Sales\Support\Gateways\Square;
use App\Support\CompanyContext;
use App\Support\Enums\ActivityEvent;
use App\Support\Money;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

/**
 * Card and PayPal payments, from the first click to the receipt and back again. A payment counts only when the provider
 * itself says so: on the customer's return, while the cashier waits, and every minute for tabs that were closed (payments:sync).
 */
final class OnlinePayments
{
    /** An unpaid attempt can still be paid for this long. */
    private const OPEN_DAYS = 7;

    private const COUNTER_MINUTES = 15;

    /** A payment page is handed out again for this long, instead of a new one. */
    private const REUSE_MINUTES = 60;

    public function __construct(
        private readonly InvoiceService $invoices,
        private readonly CompanyContext $context,
        private readonly Notifier $notifier,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * How the customer can pay what is still open on an order, the way they chose first.
     *
     * @return list<array{id: string, label: string, url: string, external: bool}>
     */
    public static function options(Company $company, SalesOrder $order): array
    {
        $labels = ['square' => 'Pay by card', 'paypal' => 'Pay with PayPal', 'wise' => 'Pay with Wise'];

        return collect(PaymentGateway::online($company))->sortBy(fn ($p) => $p === $order->payment_method ? 0 : 1)
            ->map(fn ($p) => ['id' => $p, 'label' => $labels[$p], 'external' => $p === 'wise',
                'url' => $p === 'wise' ? (string) PaymentGateway::of($company, 'wise')->setting('link') : self::payUrl($order, $p)])->values()->all();
    }

    /** A link that opens the payment page of an order without signing in, for guests and emails. It gives nothing else away. */
    public static function payUrl(SalesOrder $order, string $provider): string
    {
        return url(URL::signedRoute('pay.start', ['order' => $order->id, 'provider' => $provider], absolute: false));
    }

    /**
     * Where to send the customer to pay an order. Null: there is nothing to pay (any more).
     */
    public function start(SalesOrder $order, string $provider): ?OnlinePayment
    {
        return Cache::lock("pay-order:{$order->id}", 60)->block(20, function () use ($order, $provider) {
            $earlier = OnlinePayment::query()->where('sales_order_id', $order->id)->where('status', 'pending')->get();
            foreach ($earlier as $attempt) {
                $this->sync($attempt);
            }

            $order = $order->fresh();
            $due = in_array($order->status, ['cancelled', 'rejected'], true) ? 0.0 : $order->outstanding();
            $same = null;
            foreach ($earlier->where('status', 'pending') as $attempt) {
                if (! $same && $attempt->provider === $provider && abs((float) $attempt->amount - $due) < 0.005 && $attempt->created_at->gt(now()->subMinutes(self::REUSE_MINUTES))) {
                    $same = $attempt;
                } else {
                    $this->close($attempt);
                }
            }
            if ($due <= 0.004) {
                return null;
            }

            return $same ?? $this->open($order->company()->firstOrFail(), $provider, 'web', $due, $order, null);
        });
    }

    /** A card payment at the counter, taken before the sale is saved. */
    public function counter(Company $company, string $kind, float $amount, User $user): OnlinePayment
    {
        return $this->open($company, 'square', $kind, $amount, null, $user);
    }

    private function open(Company $company, string $provider, string $kind, float $amount, ?SalesOrder $order, ?User $user): OnlinePayment
    {
        $account = PaymentGateway::of($company, $provider);
        $ready = $account && match ($kind) {
            'web' => $account->offers('online'),
            'scan' => $account->offers('counter'),
            'terminal' => $account->terminalDevice() !== null,
        };
        if (! $ready) {
            throw new GatewayException('This way to pay isn’t set up. Choose another one.');
        }

        $payment = OnlinePayment::query()->create([
            'company_id' => $company->id, 'sales_order_id' => $order?->id, 'provider' => $provider, 'kind' => $kind, 'sandbox' => $account->sandbox, 'amount' => round($amount, 2), 'created_by' => $user?->id,
        ]);
        try {
            $this->gateway($account)->open($payment, [
                'title' => $order ? "Order {$order->number}" : "Purchase at {$company->name}", 'note' => $order ? "{$company->name} {$order->number}" : "{$company->name}, counter sale",
                'return' => route('pay.done', $payment->token), 'brand' => $company->name, 'email' => $order ? CustomerMail::address($order->loadMissing('customer')->customer, $company->id) : null,
            ]);
            $payment->save();
        } catch (GatewayException $e) {
            $payment->update(['status' => 'cancelled', 'detail' => mb_substr($e->getMessage(), 0, 100)]);
            throw $e;
        }

        return $payment;
    }

    /** Asks the provider about a pending attempt and books the money when it is in. Stays pending when the provider can't be reached. */
    public function sync(OnlinePayment $payment): OnlinePayment
    {
        if ($payment->status !== 'pending') {
            return $payment;
        }
        try {
            $status = $this->gatewayOf($payment)->check($payment);
        } catch (GatewayException $e) {
            report($e);
            $payment->update(['checked_at' => now()]);

            return $payment;
        }

        match ($status->state) {
            'paid' => $this->settle($payment, $status),
            'cancelled' => $payment->update(['status' => 'cancelled', 'checked_at' => now()]),
            'pending' => $payment->update(['checked_at' => now()]),
        };

        return $payment;
    }

    /** Ends a pending attempt, unless the customer turns out to have paid it in the meantime. */
    public function close(OnlinePayment $payment): OnlinePayment
    {
        if ($this->sync($payment)->status !== 'pending') {
            return $payment;
        }
        try {
            $this->gatewayOf($payment)->close($payment);
        } catch (GatewayException $e) {
            report($e);

            return $payment;
        }

        // A terminal takes a moment to stop, and may just have taken the card.
        if ($payment->kind === 'terminal') {
            return $this->sync($payment);
        }
        $payment->update(['status' => 'cancelled']);

        return $payment;
    }

    /** One round over the attempts nobody is waiting for: every minute at first, hourly after two hours, until they are too old. */
    public function sweep(int $limit = 50): int
    {
        $due = OnlinePayment::query()->where('status', 'pending')->with('order')
            ->where(fn ($q) => $q->where('created_at', '>', now()->subHours(2))->orWhereNull('checked_at')->orWhere('checked_at', '<', now()->subHour()))
            ->orderBy('checked_at')->limit($limit)->get();
        foreach ($due as $payment) {
            $stale = $payment->kind === 'web'
                ? $payment->created_at->lt(now()->subDays(self::OPEN_DAYS)) || ! $payment->order || in_array($payment->order->status, ['cancelled', 'rejected'], true)
                : $payment->created_at->lt(now()->subMinutes(self::COUNTER_MINUTES));
            rescue(fn () => $stale ? $this->close($payment) : $this->sync($payment));
            // Its account was disconnected, so nobody can answer for it any more.
            if ($payment->status === 'pending' && $payment->created_at->lt(now()->subDays(2 * self::OPEN_DAYS))) {
                $payment->update(['status' => 'cancelled']);
            }
        }

        return $due->count();
    }

    private function settle(OnlinePayment $payment, GatewayStatus $status): void
    {
        $company = Company::query()->findOrFail($payment->company_id);
        $order = $payment->order()->first();

        $booked = $this->context->using($company, fn () => DB::transaction(function () use ($payment, $status, $company, $order) {
            // The customer's return and the minute check can get here together: only the first one books it.
            $locked = OnlinePayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === 'paid') {
                return false;
            }
            $receipt = $order?->customer_id ? $this->invoices->recordPayment($company, $order->customer()->firstOrFail(), [
                'paid_on' => today(), 'method' => $payment->provider, 'amount' => $status->amount, 'reference' => mb_substr((string) $status->paymentId, 0, 80), 'notes' => $status->detail,
            ], null, null, $order) : null;
            $locked->update([
                'status' => 'paid', 'amount' => $status->amount, 'provider_payment' => $status->paymentId, 'detail' => $status->detail,
                'payment_id' => $receipt?->id, 'paid_at' => now(), 'checked_at' => now(),
            ]);

            return true;
        }));
        $payment->refresh();

        if ($booked && $order) {
            $off = in_array($order->status, ['cancelled', 'rejected'], true);
            $what = Money::format($payment->amount).' by '.mb_strtolower(Payment::METHODS[$payment->provider])." for {$order->number}";
            $this->context->using($company, fn () => $off
                ? $this->notifier->withPermission($company->id, 'invoices.create', 'Paid after the order was called off', "{$what}. Send it back from Payments.", 'order', route('sales.payments.index'))
                : $this->notifier->withPermission($company->id, 'deliveries.create', 'Order paid', "{$what}.", 'order', route('sales.orders.show', $order)));
        }
    }

    /** How much of an order's online payments can still go back through a provider. */
    public static function refundableFor(SalesOrder $order, string $provider): float
    {
        return round(OnlinePayment::query()->where('sales_order_id', $order->id)->where('provider', $provider)->where('status', 'paid')->get()->sum(fn (OnlinePayment $p) => $p->refundable()), 2);
    }

    /** Sends part of an order's payment back to the card or PayPal account it came from. */
    public function refundOrder(SalesOrder $order, string $provider, float $amount, string $for): void
    {
        $left = round($amount, 2);
        foreach (OnlinePayment::query()->where('sales_order_id', $order->id)->where('provider', $provider)->where('status', 'paid')->orderBy('id')->lockForUpdate()->get() as $payment) {
            $take = round(min($left, $payment->refundable()), 2);
            if ($take > 0) {
                $this->sendBack($payment, $take, $for);
                $left = round($left - $take, 2);
            }
        }
        if ($left > 0.004) {
            throw new GatewayException('Only '.Money::format($amount - $left).' was paid this way. Choose another way to pay it back.');
        }
    }

    /** Sends back money that has no sale to go with it. */
    public function refundStranded(OnlinePayment $payment, User $user): float
    {
        $amount = DB::transaction(function () use ($payment, $user) {
            $locked = OnlinePayment::query()->stranded()->whereKey($payment->id)->lockForUpdate()->first()
                ?? throw new GatewayException('This payment belongs to a sale, or was sent back already. Refresh the page.');
            $receipt = $locked->payment()->with('allocations')->first();
            $amount = $receipt ? round(min($locked->refundable(), $receipt->unallocated()), 2) : $locked->refundable();
            if ($amount <= 0) {
                throw new GatewayException('This payment is used on an invoice. Refund the order instead.');
            }
            if ($receipt) {
                Payment::query()->create([
                    'company_id' => $locked->company_id, 'number' => DocumentNumber::next($locked->company()->firstOrFail(), 'RC'), 'customer_id' => $receipt->customer_id, 'sales_order_id' => $receipt->sales_order_id,
                    'paid_on' => today(), 'method' => $locked->provider, 'amount' => -$amount, 'reference' => $receipt->number, 'created_by' => $user->id,
                ]);
            }
            $this->sendBack($locked, $amount, 'unused payment');

            return $amount;
        });
        $payment->refresh();
        $this->logger->log(ActivityEvent::OnlinePaymentRefunded, 'Sent back '.Money::format($amount).' to '.$payment->label().'.');

        return $amount;
    }

    private function sendBack(OnlinePayment $payment, float $amount, string $for): void
    {
        // The same refund tried again (after a dropped connection, say) keeps its key, so the money goes back once.
        $key = substr(hash('sha256', implode('|', [$payment->token, $for, $payment->refunded, number_format($amount, 2, '.', '')])), 0, 40);
        $this->gatewayOf($payment)->refund($payment, $amount, $key, "Refund {$for}");
        $payment->update(['refunded' => round((float) $payment->refunded + $amount, 2)]);
    }

    private function gatewayOf(OnlinePayment $payment): Gateway
    {
        $account = PaymentGateway::of($payment->company_id, $payment->provider);
        if (! $account || $account->sandbox !== $payment->sandbox) {
            throw new GatewayException(PaymentGateway::PROVIDERS[$payment->provider].($payment->sandbox ? ' test mode' : '').' isn’t connected any more.');
        }

        return $this->gateway($account);
    }

    private function gateway(PaymentGateway $account): Gateway
    {
        return $account->provider === 'paypal' ? PayPal::for($account) : Square::for($account);
    }
}
