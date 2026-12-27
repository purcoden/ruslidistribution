<?php

namespace App\Modules\Sales\Support;

use App\Models\User;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Customers\Models\Customer;
use App\Modules\Inventory\Models\Location;
use App\Modules\Inventory\Support\DocumentNumber;
use App\Modules\Inventory\Support\StockEntry;
use App\Modules\Inventory\Support\StockLedger;
use App\Modules\Organization\Models\Company;
use App\Modules\Sales\Models\DeliveryNote;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\InvoiceLine;
use App\Modules\Sales\Models\Payment;
use App\Modules\Sales\Models\PaymentAllocation;
use App\Modules\Sales\Models\PaymentTerm;
use App\Modules\Sales\Models\SalesOrder;
use App\Support\Enums\ActivityEvent;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Tax invoices (raised when goods are dispatched), credit notes and customer payments.
 * Call inside a transaction when part of a larger change: numbers are taken without gaps.
 */
final class InvoiceService
{
    public function __construct(private readonly ActivityLogger $logger, private readonly StockLedger $ledger) {}

    /**
     * Raises the tax invoice for what a delivery note carries, at the prices of the order.
     */
    public function issueForDelivery(Company $company, SalesOrder $order, DeliveryNote $note, User $user): Invoice
    {
        return DB::transaction(function () use ($company, $order, $note, $user) {
            $note->loadMissing('lines');
            $order->loadMissing('customer');
            $term = $order->payment_term_id ? PaymentTerm::query()->find($order->payment_term_id) : null;
            $date = today();

            $invoice = Invoice::query()->create([
                'company_id' => $company->id, 'number' => DocumentNumber::next($company, 'INV'), 'type' => 'invoice',
                'customer_id' => $order->customer_id, 'sales_order_id' => $order->id, 'delivery_note_id' => $note->id, 'channel' => $order->channel,
                'invoice_date' => $date, 'due_date' => $term ? $term->dueDate($date)->toDateString() : $date->toDateString(),
                'payment_term_name' => $order->payment_term_name, 'customer_name' => $order->customer?->name, 'customer_abn' => $order->customer?->abn,
                'delivery_address' => $note->delivery_address, 'customer_reference' => $order->customer_reference, 'created_by' => $user->id,
                'points_earn' => Points::enabled($company) ? $company->points_earn : 0, 'referral_shares' => Referrals::shares($company, $order->customer_id),
            ]);

            // Points and promotions off an order line go with the units: shipped_base already counts the ones on this note.
            $left = $note->lines->groupBy('sales_order_line_id')->map(fn ($lines) => (float) $lines->sum('quantity_base'));
            $lines = $note->lines->map(function ($l, $i) use ($order, $left) {
                $orderLine = $order->lines->firstWhere('id', $l->sales_order_line_id);
                $from = (float) $orderLine->shipped_base - $left[$orderLine->id];
                $left[$orderLine->id] -= (float) $l->quantity_base;

                return ['variant_id' => $l->variant_id, 'source_line_id' => null, 'sku' => $l->sku, 'description' => $l->description, 'unit_name' => $l->unit_name,
                    'unit_factor' => $l->unit_factor, 'quantity' => (float) $l->quantity, 'quantity_base' => (float) $l->quantity_base,
                    'unit_price' => (float) $orderLine->unit_price, 'tax_rate' => (float) $orderLine->tax_rate,
                    'points_discount' => Points::share((float) $orderLine->points_discount, $from, $from + (float) $l->quantity_base, (float) $orderLine->quantity_base),
                    'deal_discount' => Points::share((float) $orderLine->deal_discount, $from, $from + (float) $l->quantity_base, (float) $orderLine->quantity_base), 'deal_label' => $orderLine->deal_label,
                    'unit_cost' => (float) $l->unit_cost, 'sort' => $i];
            })->all();

            // The delivery fee goes on the first invoice for its address (of the order, when it has a single one).
            $charge = $note->destination ?? $order;
            $firstInvoice = ! Invoice::query()->where('sales_order_id', $order->id)->where('type', 'invoice')->whereKeyNot($invoice->id)
                ->when($note->destination_id, fn ($q, $id) => $q->whereIn('delivery_note_id', DeliveryNote::query()->select('id')->where('destination_id', $id)))->exists();
            if ($firstInvoice && (float) $charge->delivery_fee > 0) {
                $rate = (float) $charge->delivery_gst > 0 ? CheckoutPricer::gstRate($company) : 0.0;
                $fee = ['net' => (float) $charge->delivery_fee, 'gst' => (float) $charge->delivery_gst, 'total' => round((float) $charge->delivery_fee + (float) $charge->delivery_gst, 2)];
                $price = $company->prices_include_gst ? $fee['total'] : $fee['net'];
                $lines[] = ['variant_id' => null, 'source_line_id' => null, 'sku' => 'DELIVERY', 'description' => 'Delivery', 'unit_name' => 'each', 'unit_factor' => 1,
                    'quantity' => 1.0, 'quantity_base' => 1.0, 'unit_price' => round($price, 2), 'tax_rate' => $rate, 'unit_cost' => 0.0, 'sort' => count($lines)] + $fee;
            }

            $this->fill($invoice, $company, $lines);
            $this->useOrderPayments($order, $invoice);
            Points::settleEarned($invoice);
            Tiers::review($company, $invoice->customer_id);

            $this->logger->log(ActivityEvent::InvoiceIssued, "Issued tax invoice {$invoice->number} for {$order->number} (".Money::format($invoice->total).', due '.$invoice->due_date->format('d/m/Y').').');

            return $invoice;
        });
    }

    /**
     * Credit note for part or all of an invoice. Goods can go back to stock (batch-tracked items are not restocked).
     *
     * @param  array<int, float|string>  $quantities  invoice line id => quantity in the line's unit
     */
    public function creditNote(Company $company, Invoice $invoice, array $quantities, ?Location $restock, ?string $reason, User $user): Invoice
    {
        return DB::transaction(function () use ($company, $invoice, $quantities, $restock, $reason, $user) {
            $invoice = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail()->load('lines');
            if ($invoice->isCreditNote()) {
                throw ValidationException::withMessages(['invoice' => 'A credit note can’t be credited again.']);
            }
            if ($restock && ! $restock->servesCompany($company->id)) {
                throw ValidationException::withMessages(['location_id' => "{$restock->name} doesn't hold stock for {$company->name}."]);
            }

            $credited = InvoiceLine::query()->whereIn('source_line_id', $invoice->lines->modelKeys())->selectRaw('source_line_id, sum(quantity) as qty')->groupBy('source_line_id')->pluck('qty', 'source_line_id');
            $lines = [];
            $errors = [];
            foreach ($invoice->lines as $line) {
                $qty = round((float) ($quantities[$line->id] ?? 0), 3);
                if ($qty <= 0) {
                    continue;
                }
                $before = (float) ($credited[$line->id] ?? 0);
                $left = round((float) $line->quantity - $before, 3);
                if ($qty > $left + 0.0005) {
                    $errors["quantities.{$line->id}"] = "{$line->sku}: only ".StockLedger::qty($left).' left to credit.';

                    continue;
                }
                $lines[] = ['variant_id' => $line->variant_id, 'source_line_id' => $line->id, 'sku' => $line->sku, 'description' => $line->description, 'unit_name' => $line->unit_name,
                    'unit_factor' => $line->unit_factor, 'quantity' => $qty, 'quantity_base' => round($qty * $line->unit_factor, 3),
                    'unit_price' => (float) $line->unit_price, 'tax_rate' => (float) $line->tax_rate, 'unit_cost' => (float) $line->unit_cost, 'sort' => count($lines),
                    'points_discount' => Points::share((float) $line->points_discount, $before, $before + $qty, (float) $line->quantity),
                    'deal_discount' => Points::share((float) $line->deal_discount, $before, $before + $qty, (float) $line->quantity), 'deal_label' => $line->deal_label,
                    // A whole line is credited for exactly what it was invoiced at.
                ] + ($qty === (float) $line->quantity ? ['net' => (float) $line->net, 'gst' => (float) $line->gst, 'total' => (float) $line->total] : []);
            }
            if ($errors) {
                throw ValidationException::withMessages($errors);
            }
            if ($lines === []) {
                throw ValidationException::withMessages(['quantities' => 'Enter a quantity to credit on at least one line.']);
            }

            $note = Invoice::query()->create([
                'company_id' => $company->id, 'number' => DocumentNumber::next($company, 'CN'), 'type' => 'credit_note', 'customer_id' => $invoice->customer_id,
                'sales_order_id' => $invoice->sales_order_id, 'invoice_id' => $invoice->id, 'channel' => $invoice->channel, 'invoice_date' => today(), 'due_date' => today(),
                'customer_name' => $invoice->customer_name, 'customer_abn' => $invoice->customer_abn, 'notes' => $reason ?: null, 'created_by' => $user->id,
            ]);
            $this->fill($note, $company, $lines);

            if ($note->total > (float) $invoice->total - (float) $invoice->amount_credited + 0.004) {
                throw ValidationException::withMessages(['quantities' => 'The credit is more than is left on this invoice.']);
            }
            $invoice->update(['amount_credited' => round((float) $invoice->amount_credited + (float) $note->total, 2)]);
            Points::settleEarned($invoice);
            Tiers::review($company, $invoice->customer_id);

            $skipped = [];
            if ($restock) {
                $entries = [];
                foreach ($note->lines()->with('variant.product')->get() as $line) {
                    if (! $line->variant || $line->variant->product->type !== 'stock') {
                        continue;
                    }
                    if ($line->variant->product->track_expiry) {
                        $skipped[] = $line->sku;

                        continue;
                    }
                    $entries[] = new StockEntry($line->variant, $restock->id, (float) $line->quantity_base, null, (float) $line->unit_cost);
                }
                if ($entries) {
                    $this->ledger->post('sale_return', $note, $note->number, $entries);
                }
            }

            $this->logger->log(ActivityEvent::CreditNoteIssued, "Issued credit note {$note->number} of ".Money::format($note->total)." against {$invoice->number}".($restock ? " (goods back to {$restock->name})" : '').($skipped ? '. Not restocked (batch tracked): '.implode(', ', $skipped) : '').'.');
            $note->setAttribute('not_restocked', $skipped);

            return $note;
        });
    }

    /**
     * Records money received and ties it to invoices. Without allocations it is allocated to the oldest invoices first.
     * For an order it only goes to that order's invoices; the rest waits for the ones still to come.
     *
     * @param  array{paid_on: string, method: string, amount: float|string, reference: ?string, notes: ?string}  $data
     * @param  array<int, float|string>|null  $allocations  invoice id => amount
     */
    public function recordPayment(Company $company, Customer $customer, array $data, ?array $allocations, ?User $user, ?SalesOrder $order = null): Payment
    {
        return DB::transaction(function () use ($company, $customer, $data, $allocations, $user, $order) {
            if ($order) {
                // Wait for a dispatch that is raising this order's invoice.
                SalesOrder::query()->whereKey($order->id)->lockForUpdate()->first();
            }
            $amount = round((float) $data['amount'], 2);
            $open = Invoice::query()->where('company_id', $company->id)->where('customer_id', $customer->id)->when($order, fn ($q) => $q->where('sales_order_id', $order->id))->open()->orderBy('due_date')->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            if ($allocations === null) {
                $allocations = [];
                $left = $amount;
                foreach ($open as $invoice) {
                    $take = min($left, $invoice->balance());
                    if ($take > 0) {
                        $allocations[$invoice->id] = $take;
                        $left = round($left - $take, 2);
                    }
                }
            }
            $allocations = collect($allocations)->map(fn ($v) => round((float) $v, 2))->filter(fn ($v) => $v > 0);

            foreach ($allocations as $invoiceId => $value) {
                $invoice = $open->get($invoiceId);
                if (! $invoice) {
                    throw ValidationException::withMessages(['allocations' => 'One of the invoices is not open for this customer.']);
                }
                if ($value > $invoice->balance() + 0.004) {
                    throw ValidationException::withMessages(["allocations.{$invoiceId}" => "{$invoice->number}: only ".Money::format($invoice->balance()).' is owing.']);
                }
            }
            if ($allocations->sum() > $amount + 0.004) {
                throw ValidationException::withMessages(['amount' => 'The invoices add up to more than the amount received.']);
            }

            $payment = Payment::query()->create([
                'company_id' => $company->id, 'number' => DocumentNumber::next($company, 'RC'), 'customer_id' => $customer->id, 'sales_order_id' => $order?->id, 'paid_on' => $data['paid_on'],
                'method' => $data['method'], 'amount' => $amount, 'reference' => $data['reference'] ?? null, 'notes' => $data['notes'] ?? null, 'created_by' => $user?->id,
            ]);
            foreach ($allocations as $invoiceId => $value) {
                PaymentAllocation::query()->create(['payment_id' => $payment->id, 'invoice_id' => $invoiceId, 'amount' => $value]);
                $open->get($invoiceId)->increment('amount_paid', $value);
                Points::settleEarned($open->get($invoiceId));
            }
            Tiers::review($company, $customer->id);

            $left = round($amount - $allocations->sum(), 2);
            $this->logger->log(ActivityEvent::PaymentRecorded, "Recorded payment {$payment->number} of ".Money::format($amount)." from {$customer->name}".($allocations->isNotEmpty() ? ' against '.Invoice::query()->whereKey($allocations->keys())->pluck('number')->implode(', ') : '').($left > 0 ? '. '.Money::format($left).(' kept '.($order ? "for {$order->number}" : 'as credit')) : '').'.');

            return $payment->load('allocations');
        });
    }

    /**
     * Pays a new invoice with money already received for its order.
     */
    private function useOrderPayments(SalesOrder $order, Invoice $invoice): void
    {
        foreach (Payment::query()->where('sales_order_id', $order->id)->with('allocations')->orderBy('id')->lockForUpdate()->get() as $payment) {
            $take = min($payment->unallocated(), $invoice->balance());
            if ($take > 0) {
                PaymentAllocation::query()->create(['payment_id' => $payment->id, 'invoice_id' => $invoice->id, 'amount' => $take]);
                $invoice->increment('amount_paid', $take);
            }
        }
    }

    /**
     * Writes the lines of a new invoice or credit note and its totals. A line that already has its amounts keeps them.
     *
     * @param  list<array<string, mixed>>  $lines
     */
    public function fill(Invoice $invoice, Company $company, array $lines): void
    {
        $totals = ['net' => 0.0, 'gst' => 0.0, 'total' => 0.0];
        foreach ($lines as $line) {
            $line += OrderPricer::amounts($line['quantity'], $line['unit_price'], $line['tax_rate'], (bool) $company->prices_include_gst, ($line['points_discount'] ?? 0) + ($line['deal_discount'] ?? 0));
            InvoiceLine::query()->create($line + ['invoice_id' => $invoice->id]);
            $totals['net'] += $line['net'];
            $totals['gst'] += $line['gst'];
            $totals['total'] += $line['total'];
        }
        $invoice->update(['subtotal' => round($totals['net'], 2), 'gst' => round($totals['gst'], 2), 'total' => round($totals['total'], 2)]);
    }
}
