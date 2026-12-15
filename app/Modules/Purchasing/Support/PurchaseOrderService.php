<?php

namespace App\Modules\Purchasing\Support;

use App\Models\User;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Activity\Support\Notifier;
use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Inventory\Models\Location;
use App\Modules\Inventory\Support\ApprovalLimit;
use App\Modules\Inventory\Support\DocumentNumber;
use App\Modules\Organization\Models\Company;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\PurchaseOrderLine;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Purchasing\Models\SupplierVariant;
use App\Modules\Purchasing\Support\Concerns\LocksOrders;
use App\Modules\Settings\Models\TaxCode;
use App\Support\CompanyAccess;
use App\Support\Enums\ActivityEvent;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PurchaseOrderService
{
    use LocksOrders;

    public function __construct(
        private readonly ActivityLogger $logger,
        private readonly Notifier $notifier,
        private readonly CompanyAccess $access,
    ) {}

    /**
     * Creates or changes an order. Changing an order that was already submitted, approved or sent
     * puts it back to draft: it has to be submitted (and approved) again.
     *
     * @param  array{supplier: Supplier, location: Location, currency: string, exchange_rate: float, order_date: string, expected_date: ?string, note: ?string}  $data
     * @param  list<array{variant: ProductVariant, unit: ProductUnit, quantity: float, price: float, discount: float, tax: TaxCode}>  $lines
     */
    public function save(Company $company, ?PurchaseOrder $order, array $data, array $lines, User $user): PurchaseOrder
    {
        $supplier = $data['supplier'];

        if ($supplier->company_id !== $company->id || ! $supplier->active) {
            throw ValidationException::withMessages(['supplier_id' => 'Choose an active supplier of '.$company->name.'.']);
        }
        if (! $data['location']->active || ! $data['location']->servesCompany($company->id)) {
            throw ValidationException::withMessages(['location_id' => "{$data['location']->name} doesn't hold stock for {$company->name}."]);
        }

        $wasStatus = $order?->status;

        $order = DB::transaction(function () use ($company, $order, $data, $lines, $user, $supplier) {
            if ($order) {
                $order = PurchaseOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
                $order->load('lines');
                if (! $order->isEditable() || $order->hasReceipts()) {
                    throw ValidationException::withMessages(['order' => "{$order->number} can't be changed once goods have been received or it's {$order->statusLabel()}."]);
                }
            }

            $attributes = [
                'supplier_id' => $supplier->id, 'location_id' => $data['location']->id, 'currency' => $data['currency'],
                'exchange_rate' => $data['currency'] === 'AUD' ? 1 : $data['exchange_rate'],
                'order_date' => $data['order_date'], 'expected_date' => $data['expected_date'], 'note' => $data['note'],
            ];

            if ($order) {
                $back = $order->status !== 'draft';
                $order->fill($attributes + ($back ? ['status' => 'draft', 'revision' => $order->revision + 1, 'approved_by' => null, 'approved_at' => null, 'decision_note' => null] : []))->save();
                $order->lines()->delete();
            } else {
                $order = PurchaseOrder::query()->create($attributes + [
                    'company_id' => $company->id, 'number' => DocumentNumber::next($company, 'PO'), 'status' => 'draft', 'created_by' => $user->id,
                ]);
            }

            $subtotal = $tax = 0.0;
            foreach ($lines as $i => $line) {
                $amounts = PurchaseOrderLine::amounts($line['quantity'], $line['price'], $line['discount'], (float) $line['tax']->rate);
                $order->lines()->create([
                    'variant_id' => $line['variant']->id, 'unit_id' => $line['unit']->id, 'unit_name' => $line['unit']->name, 'unit_factor' => max(1, (int) $line['unit']->factor),
                    'quantity' => $line['quantity'], 'price' => $line['price'], 'discount_percent' => $line['discount'],
                    'tax_code_id' => $line['tax']->id, 'tax_rate' => $line['tax']->rate, 'sort' => $i,
                ] + $amounts);
                $subtotal += $amounts['line_total'];
                $tax += $amounts['tax_amount'];
            }

            $order->update(['subtotal' => round($subtotal, 2), 'tax_total' => round($tax, 2), 'total' => round($subtotal + $tax, 2)]);

            // The supplier's own code is remembered as soon as it's typed, for the PDF and the next order.
            foreach ($lines as $line) {
                if (! empty($line['supplier_sku'])) {
                    SupplierVariant::query()->updateOrCreate(['supplier_id' => $supplier->id, 'variant_id' => $line['variant']->id], ['company_id' => $company->id, 'supplier_sku' => $line['supplier_sku']]);
                }
            }

            return $order;
        });

        $summary = "{$order->number} for {$supplier->name}, ".Money::format($order->total, $order->currency);
        if ($wasStatus === null) {
            $this->logger->log(ActivityEvent::PurchaseOrderCreated, "Created purchase order {$summary}.");
        } else {
            $this->logger->log(ActivityEvent::PurchaseOrderUpdated, "Changed purchase order {$summary}".($wasStatus !== 'draft' ? '. It needs to be submitted and approved again.' : '.'));
        }

        return $order;
    }

    /**
     * Draft → approved, or → awaiting approval when the AUD total is above the company's limit and the
     * person can't approve orders.
     */
    public function submit(PurchaseOrder $order, User $user): PurchaseOrder
    {
        $company = $order->company()->firstOrFail();
        $valueAud = $order->toAud((float) $order->total);
        $pending = ApprovalLimit::needsApproval($company->po_approval_limit, $valueAud) && ! $this->access->can($user, 'purchasing.approve', $company->id);

        DB::transaction(function () use ($order, $user, $pending) {
            $locked = $this->lockOrder($order, ['draft']);
            if (! $locked->lines()->exists()) {
                throw ValidationException::withMessages(['order' => 'Add at least one item before submitting.']);
            }
            $pending
                ? $locked->update(['status' => 'awaiting_approval', 'decision_note' => null])
                : $this->markApproved($locked, $user);
        });

        if ($pending) {
            $this->logger->log(ActivityEvent::PurchaseOrderSubmitted, "Submitted purchase order {$order->number} for approval (".Money::format($valueAud).').');
            $this->notifier->withPermission($company->id, 'purchasing.approve', "Purchase order {$order->number} needs approval",
                "{$user->name}: ".Money::format($order->total, $order->currency).' to '.$order->supplier()->value('name').'.', 'purchasing', route('purchasing.orders.show', $order));
        } else {
            $this->logger->log(ActivityEvent::PurchaseOrderApproved, "Approved purchase order {$order->number} on submit.");
        }

        return $order->refresh();
    }

    public function approve(PurchaseOrder $order, User $user): void
    {
        DB::transaction(fn () => $this->markApproved($this->lockOrder($order, ['awaiting_approval']), $user));

        $order->refresh()->loadMissing('creator');
        $this->logger->log(ActivityEvent::PurchaseOrderApproved, "Approved purchase order {$order->number}.");
        $this->tellCreator($order, $user, "Purchase order {$order->number} approved", 'You can send it to the supplier now.');
    }

    public function reject(PurchaseOrder $order, User $user, ?string $note): void
    {
        DB::transaction(fn () => $this->lockOrder($order, ['awaiting_approval'])->update(['status' => 'draft', 'decision_note' => $note]));

        $order->refresh()->loadMissing('creator');
        $this->logger->log(ActivityEvent::PurchaseOrderRejected, "Sent purchase order {$order->number} back to draft".($note ? ": {$note}" : '.'));
        $this->tellCreator($order, $user, "Purchase order {$order->number} not approved", $note ?: 'It is back in draft.');
    }

    public function markSent(PurchaseOrder $order, User $user, ?string $sentTo): void
    {
        DB::transaction(fn () => $this->lockOrder($order, ['approved', 'sent', 'partially_received'])->update(array_filter([
            'status' => $order->status === 'partially_received' ? null : 'sent',
            'sent_by' => $user->id, 'sent_at' => now(), 'sent_to' => $sentTo,
        ], fn ($v) => $v !== null)));

        $this->logger->log(ActivityEvent::PurchaseOrderSent, "Sent purchase order {$order->number}".($sentTo ? " to {$sentTo}." : ' (marked as sent).'));
    }

    public function cancel(PurchaseOrder $order): void
    {
        DB::transaction(function () use ($order) {
            $locked = $this->lockOrder($order, ['draft', 'awaiting_approval', 'approved', 'sent']);
            if ($locked->load('lines')->hasReceipts()) {
                throw ValidationException::withMessages(['order' => 'Goods have been received on this order. Close it instead.']);
            }
            $locked->update(['status' => 'cancelled', 'closed_at' => now()]);
        });

        $this->logger->log(ActivityEvent::PurchaseOrderCancelled, "Cancelled purchase order {$order->number}.");
    }

    /**
     * Stops waiting for the rest of a partly received order.
     */
    public function close(PurchaseOrder $order): void
    {
        DB::transaction(fn () => $this->lockOrder($order, ['partially_received', 'received'])->update(['status' => 'closed', 'closed_at' => now()]));
        $this->logger->log(ActivityEvent::PurchaseOrderClosed, "Closed purchase order {$order->number}.");
    }

    private function markApproved(PurchaseOrder $order, User $user): void
    {
        $order->update(['status' => 'approved', 'approved_by' => $user->id, 'approved_at' => now(), 'decision_note' => null]);
        $this->rememberPrices($order);
    }

    /**
     * Keeps the supplier's last price per SKU, for the next order and the supplier's price history.
     */
    private function rememberPrices(PurchaseOrder $order): void
    {
        foreach ($order->lines()->get() as $line) {
            SupplierVariant::query()->updateOrCreate(
                ['supplier_id' => $order->supplier_id, 'variant_id' => $line->variant_id],
                ['company_id' => $order->company_id, 'last_price' => $line->price, 'last_currency' => $order->currency, 'last_unit_id' => $line->unit_id, 'last_ordered_at' => $order->order_date],
            );
        }
    }

    private function tellCreator(PurchaseOrder $order, User $actor, string $title, string $body): void
    {
        if ($order->creator && ! $order->creator->is($actor)) {
            $this->notifier->user($order->creator, $title, $body, 'purchasing', route('purchasing.orders.show', $order), $order->company_id);
        }
    }
}
