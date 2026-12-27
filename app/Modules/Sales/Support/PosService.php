<?php

namespace App\Modules\Sales\Support;

use App\Models\User;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerProfile;
use App\Modules\Inventory\Models\Location;
use App\Modules\Inventory\Support\DocumentNumber;
use App\Modules\Inventory\Support\StockEntry;
use App\Modules\Inventory\Support\StockLedger;
use App\Modules\Organization\Models\Company;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\OnlinePayment;
use App\Modules\Sales\Models\Payment;
use App\Modules\Sales\Models\PaymentAllocation;
use App\Modules\Sales\Models\PaymentTerm;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesOrderLine;
use App\Support\Enums\ActivityEvent;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Over-the-counter sale: priced on the server, paid in full, stock leaves the shop immediately and a tax invoice is issued.
 */
final class PosService
{
    public function __construct(
        private readonly OrderPricer $pricer,
        private readonly InvoiceService $invoices,
        private readonly StockLedger $ledger,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $lines  variant_id, unit_id, quantity (prices are always the quoted ones)
     * @param  list<array{method: string, amount?: float|string, online_payment?: ?string}>  $tenders  method "account" (alone) charges a customer's account on its payment terms; "square" names a card payment that has come in (online_payment)
     * @return array{order: SalesOrder, invoice: Invoice, change: float}
     */
    public function sell(Company $company, Location $location, array $lines, array $tenders, ?Customer $customer, User $user, float $discountPercent = 0, ?string $notes = null): array
    {
        $discountPercent = round(max(0, $discountPercent), 2);
        if ($discountPercent > (float) $company->pos_max_discount && ! $user->can('orders.approve')) {
            throw ValidationException::withMessages(['discount_percent' => 'Discounts above '.PriceRule::percent($company->pos_max_discount).' need a manager.']);
        }
        $onAccount = collect($tenders)->contains(fn ($t) => $t['method'] === 'account');
        if ($onAccount && (count($tenders) > 1 || ! $customer)) {
            throw ValidationException::withMessages(['tenders' => 'An account sale needs a partner and can’t be split with other payments.']);
        }
        if (! $location->servesCompany($company->id)) {
            throw ValidationException::withMessages(['location_id' => "{$location->name} doesn't hold stock for {$company->name}."]);
        }
        $profile = $customer ? CustomerProfile::query()->where('company_id', $company->id)->where('customer_id', $customer->id)->first() : null;
        if ($customer && ! $profile) {
            throw ValidationException::withMessages(['customer_id' => "{$customer->name} isn't a customer of {$company->name}."]);
        }
        $lines = array_map(fn ($l) => collect($l)->only(['variant_id', 'unit_id', 'quantity'])->all(), $lines);

        $result = DB::transaction(function () use ($company, $location, $lines, $tenders, $customer, $profile, $user, $discountPercent, $onAccount, $notes) {
            $tenders = $this->withCardPayments($company, $tenders);
            $priced = $this->pricer->price($company, $profile, $lines, null, true, $discountPercent, 'discount');
            $total = $priced['total'];
            $term = null;

            if ($onAccount) {
                $term = ($profile->payment_term_id ? PaymentTerm::query()->find($profile->payment_term_id) : null) ?? PaymentTerm::defaultFor($company->id);
                if (! $term || $term->type === 'prepaid') {
                    throw ValidationException::withMessages(['tenders' => "{$customer->name} has no account terms; take payment now."]);
                }
                $check = CreditCheck::evaluate($profile, $company, $total);
                $reasons = array_merge($check['approval'], $priced['below_cost']);
                if ($check['refuse'] || $reasons) {
                    throw ValidationException::withMessages(['tenders' => $check['refuse'] ?? 'Can’t sell on account: '.implode('; ', $reasons).'.']);
                }
                $tenders = [];
            } elseif ($priced['below_cost'] && ! $user->can('orders.approve')) {
                throw ValidationException::withMessages(['discount_percent' => 'That discount takes '.implode(', ', $priced['below_cost']).'.']);
            }

            $paid = round(array_sum(array_map(fn ($t) => max(0, (float) $t['amount']), $tenders)), 2);
            $cash = round(array_sum(array_map(fn ($t) => $t['method'] === 'cash' ? max(0, (float) $t['amount']) : 0, $tenders)), 2);
            if (! $onAccount && $paid + 0.004 < $total) {
                throw ValidationException::withMessages(['tenders' => 'Received '.Money::format($paid).' of '.Money::format($total).'.']);
            }
            $change = round($paid - $total, 2);
            if ($change > $cash + 0.004) {
                throw ValidationException::withMessages(['tenders' => 'Only cash can be over-paid; change would be '.Money::format($change).'.']);
            }

            $number = DocumentNumber::next($company, 'POS');
            $order = SalesOrder::query()->create([
                'company_id' => $company->id, 'number' => $number, 'channel' => 'pos', 'customer_id' => $customer?->id, 'order_date' => today(),
                'subtotal' => $priced['subtotal'], 'gst' => $priced['gst'], 'total' => $total, 'status' => 'completed', 'created_by' => $user->id,
                'delivery_method' => 'pickup', 'payment_method' => $onAccount ? 'account' : null, 'discount_percent' => $discountPercent, 'notes' => $notes ?: null,
                'payment_term_id' => $term?->id, 'payment_term_name' => $term?->name,
            ]);

            $entries = [];
            foreach ($priced['lines'] as $i => $line) {
                $variant = $line['variant_id'];
                $order->lines()->save(new SalesOrderLine(collect($line)->except(OrderPricer::NOT_STORED)->all() + ['sort' => $i, 'shipped_base' => $line['quantity_base']]));
                $entries[] = new StockEntry(ProductVariant::query()->findOrFail($variant), $location->id, -$line['quantity_base'], null, null, false, "POS {$number}");
            }
            $this->ledger->post('sale', $order, $number, $entries);

            $invoice = Invoice::query()->create([
                'company_id' => $company->id, 'number' => DocumentNumber::next($company, 'INV'), 'type' => 'invoice', 'customer_id' => $customer?->id, 'sales_order_id' => $order->id,
                'channel' => 'pos', 'invoice_date' => today(), 'due_date' => $term ? $term->dueDate(today())->toDateString() : today(), 'payment_term_name' => $term?->name, 'customer_name' => $customer?->name, 'customer_abn' => $customer?->abn, 'created_by' => $user->id,
                'points_earn' => $customer && Points::enabled($company) ? $company->points_earn : 0, 'referral_shares' => Referrals::shares($company, $customer?->id),
            ]);
            $this->invoices->fill($invoice, $company, $order->lines()->get()->map(fn ($l, $i) => [
                'variant_id' => $l->variant_id, 'source_line_id' => null, 'sku' => $l->sku, 'description' => $l->description, 'unit_name' => $l->unit_name, 'unit_factor' => $l->unit_factor,
                'quantity' => (float) $l->quantity, 'quantity_base' => (float) $l->quantity_base, 'unit_price' => (float) $l->unit_price, 'tax_rate' => (float) $l->tax_rate,
                'deal_discount' => (float) $l->deal_discount, 'deal_label' => $l->deal_label, 'unit_cost' => (float) $l->unit_cost, 'sort' => $i,
            ])->all());
            $invoice->refresh();

            // Non-cash first, cash last, so change comes out of the cash.
            usort($tenders, fn ($a, $b) => ($a['method'] === 'cash') <=> ($b['method'] === 'cash'));
            $left = (float) $invoice->total;
            foreach ($tenders as $t) {
                $take = round(min($left, max(0, (float) $t['amount'])), 2);
                if ($take <= 0) {
                    continue;
                }
                $payment = Payment::query()->create([
                    'company_id' => $company->id, 'number' => DocumentNumber::next($company, 'RC'), 'customer_id' => $customer?->id, 'paid_on' => today(),
                    'method' => $t['method'], 'amount' => $take, 'reference' => $number, 'notes' => $t['card']->detail ?? null, 'created_by' => $user->id,
                ]);
                ($t['card'] ?? null)?->update(['payment_id' => $payment->id, 'sales_order_id' => $order->id]);
                PaymentAllocation::query()->create(['payment_id' => $payment->id, 'invoice_id' => $invoice->id, 'amount' => $take]);
                $invoice->increment('amount_paid', $take);
                $left = round($left - $take, 2);
            }
            Points::settleEarned($invoice);
            Tiers::review($company, $customer?->id);

            return [$order, $invoice->refresh(), $change];
        });

        [$order, $invoice, $change] = $result;
        $this->logger->log(ActivityEvent::PosSale, "POS sale {$order->number} at {$location->name}: ".Money::format($order->total)." ({$invoice->number}).");

        return ['order' => $order, 'invoice' => $invoice, 'change' => $change];
    }

    /**
     * Puts the amount Square really took on its tenders, and makes sure each payment is used for one sale only.
     *
     * @param  list<array<string, mixed>>  $tenders
     * @return list<array<string, mixed>>
     */
    private function withCardPayments(Company $company, array $tenders): array
    {
        $used = [];
        foreach ($tenders as $i => $tender) {
            if ($tender['method'] !== 'square') {
                continue;
            }
            $card = OnlinePayment::query()->where('company_id', $company->id)->where('token', (string) ($tender['online_payment'] ?? ''))->whereIn('kind', ['scan', 'terminal'])->lockForUpdate()->first();
            if (! $card || $card->status !== 'paid' || $card->sales_order_id || (float) $card->refunded > 0 || in_array($card->id, $used, true)) {
                throw ValidationException::withMessages(['tenders' => 'That card payment hasn’t come in, or was used for another sale.']);
            }
            $used[] = $card->id;
            $tenders[$i] = ['method' => 'square', 'amount' => (float) $card->amount, 'card' => $card];
        }

        return $tenders;
    }
}
