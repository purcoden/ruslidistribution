<?php

namespace App\Modules\Sales\Support;

use App\Models\User;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Activity\Support\Notifier;
use App\Modules\Inventory\Models\Location;
use App\Modules\Inventory\Support\DocumentNumber;
use App\Modules\Inventory\Support\StockEntry;
use App\Modules\Inventory\Support\StockLedger;
use App\Modules\Organization\Models\Company;
use App\Modules\Sales\Models\DeliveryNote;
use App\Modules\Sales\Models\DeliveryNoteLine;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\SalesOrder;
use App\Support\Enums\ActivityEvent;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Dispatching an order: stock leaves the chosen location (earliest expiry first), the order's reserved
 * quantity is reduced, and the tax invoice is raised for exactly what left. One delivery note goes to one address.
 */
final class DeliveryService
{
    public function __construct(
        private readonly StockLedger $ledger,
        private readonly InvoiceService $invoices,
        private readonly ActivityLogger $logger,
        private readonly Notifier $notifier,
    ) {}

    /**
     * @param  array<int, float|string>  $quantities  order line id => quantity to send now, in the line's unit
     * @param  bool  $unpaid  send an order that should be paid first anyway (needs orders.approve)
     * @return array{note: DeliveryNote, invoice: Invoice}
     */
    public function dispatch(Company $company, SalesOrder $order, Location $location, array $quantities, ?string $notes, User $user, bool $unpaid = false): array
    {
        if (! $location->servesCompany($company->id)) {
            throw ValidationException::withMessages(['location_id' => "{$location->name} doesn't hold stock for {$company->name}."]);
        }

        $result = DB::transaction(function () use ($company, $order, $location, $quantities, $notes, $user, $unpaid) {
            $order = SalesOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail()->load(['lines.variant.product', 'destinations']);

            if ($order->status !== 'confirmed') {
                throw ValidationException::withMessages(['order' => "{$order->number} is {$order->statusLabel()} and can't be dispatched."]);
            }

            $owing = $order->awaitsPayment() ? $order->outstanding() : 0.0;
            if ($owing > 0 && ! ($unpaid && $user->can('orders.approve'))) {
                throw ValidationException::withMessages(['order' => "{$order->number} is paid before delivery and ".Money::format($owing).' is still to come. Record the payment first.']);
            }

            $send = [];
            $errors = [];
            foreach ($order->lines as $line) {
                $qty = round((float) ($quantities[$line->id] ?? 0), 3);
                if ($qty <= 0) {
                    continue;
                }
                $base = round($qty * $line->unit_factor, 3);
                if ($base > $line->remainingBase() + 0.0005) {
                    $errors["quantities.{$line->id}"] = "{$line->sku}: only ".StockLedger::qty($line->remainingBase() / $line->unit_factor)." {$line->unit_name} left to send.";

                    continue;
                }
                $send[] = [$line, $qty, $base];
            }
            if ($errors) {
                throw ValidationException::withMessages($errors);
            }
            if ($send === []) {
                throw ValidationException::withMessages(['quantities' => 'Enter a quantity to send on at least one line.']);
            }

            $stops = collect($send)->map(fn ($s) => $s[0]->destination_id)->unique();
            if ($stops->count() > 1) {
                throw ValidationException::withMessages(['quantities' => 'These items go to different addresses. Dispatch each address on its own.']);
            }
            $stop = $order->destinations->firstWhere('id', $stops->first());

            $note = DeliveryNote::query()->create([
                'destination_id' => $stop?->id,
                'company_id' => $company->id, 'number' => DocumentNumber::next($company, 'DN'), 'sales_order_id' => $order->id, 'customer_id' => $order->customer_id,
                'location_id' => $location->id, 'status' => 'dispatched', 'delivery_address' => $stop ? mb_substr($stop->recipient.' · '.$stop->oneLine(), 0, 300) : $order->delivery_address, 'notes' => $notes ?: null,
                'dispatched_by' => $user->id, 'dispatched_at' => now(),
            ]);

            $entries = [];
            foreach ($send as [$line, $qty, $base]) {
                $cost = StockLedger::costOf($line->variant);
                DeliveryNoteLine::query()->create([
                    'delivery_note_id' => $note->id, 'sales_order_line_id' => $line->id, 'variant_id' => $line->variant_id, 'sku' => $line->sku, 'description' => $line->description,
                    'unit_name' => $line->unit_name, 'unit_factor' => $line->unit_factor, 'quantity' => $qty, 'quantity_base' => $base, 'unit_cost' => round($cost, 4),
                ]);
                $entries[] = new StockEntry($line->variant, $location->id, -$base, null, null, false, "Order {$order->number}");
                $line->increment('shipped_base', $base);
            }
            $this->ledger->post('sale', $note, $note->number, $entries);

            $order->load('lines');
            if ($order->lines->every(fn ($l) => $l->remainingBase() <= 0)) {
                $order->update(['status' => 'completed']);
            }

            $invoice = $this->invoices->issueForDelivery($company, $order, $note, $user);

            return [$note, $invoice, $order, $owing];
        });

        [$note, $invoice, $order, $owing] = $result;
        $this->logger->log(ActivityEvent::DeliveryDispatched, "Dispatched {$note->number} for {$order->number} from {$location->name} ({$note->lines()->count()} lines)".($order->status === 'completed' ? '. Order complete' : '. Part of the order is still to send').($owing > 0 ? '. Sent before '.Money::format($owing).' was paid' : '').'.');

        if ($order->created_by && $order->created_by !== $user->id && ($creator = User::query()->find($order->created_by))) {
            $this->notifier->user($creator, 'Order dispatched', "{$user->name} dispatched {$note->number} for {$order->number}.", 'order', route('sales.orders.show', $order), $company->id);
        }

        CustomerMail::invoiceIssued($company, $invoice);

        return ['note' => $note, 'invoice' => $invoice];
    }

    public function markDelivered(DeliveryNote $note, ?string $receivedBy, User $user): DeliveryNote
    {
        $note = DB::transaction(function () use ($note, $receivedBy) {
            $locked = DeliveryNote::query()->whereKey($note->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'dispatched') {
                throw ValidationException::withMessages(['note' => "{$locked->number} is already delivered."]);
            }
            $locked->update(['status' => 'delivered', 'delivered_at' => now(), 'received_by' => $receivedBy ?: null]);

            return $locked;
        });

        $this->logger->log(ActivityEvent::DeliveryCompleted, "Delivery {$note->number} handed over".($receivedBy ? " to {$receivedBy}" : '').'.');

        return $note;
    }
}
