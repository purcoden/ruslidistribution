<?php

namespace App\Modules\Purchasing\Support;

use App\Models\User;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Activity\Support\Notifier;
use App\Modules\Inventory\Models\StockBatch;
use App\Modules\Inventory\Support\DocumentNumber;
use App\Modules\Inventory\Support\StockEntry;
use App\Modules\Inventory\Support\StockLedger;
use App\Modules\Purchasing\Models\GoodsReceipt;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Support\Concerns\LocksOrders;
use App\Support\Enums\ActivityEvent;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ReceiptService
{
    use LocksOrders;

    public function __construct(
        private readonly StockLedger $ledger,
        private readonly ActivityLogger $logger,
        private readonly Notifier $notifier,
    ) {}

    /**
     * Posts goods received against an order: stock goes up at the order price converted to AUD at the actual
     * rate (GST excluded, unless the company isn't registered for GST), which updates the average cost.
     *
     * @param  array<int, array{quantity: float, batch_id?: ?int, batch_number?: ?string, expiry_date?: ?string}>  $received  order line id => input
     * @param  array{exchange_rate: ?float, delivery_note: ?string, supplier_invoice: ?string, note: ?string, damage_note: ?string, photo_path: ?string}  $meta
     */
    public function receive(PurchaseOrder $order, array $received, array $meta, User $user): GoodsReceipt
    {
        $receipt = DB::transaction(function () use ($order, $received, $meta, $user) {
            $order = $this->lockOrder($order, PurchaseOrder::RECEIVABLE);
            $order->load(['lines.variant.product', 'company']);
            $rate = $order->isForeign() ? (float) ($meta['exchange_rate'] ?: $order->exchange_rate) : 1.0;
            $gstInCost = ! $order->company->gst_registered;
            $rows = [];

            foreach ($order->lines as $line) {
                $input = $received[$line->id] ?? null;
                $quantity = round((float) ($input['quantity'] ?? 0), 3);
                if ($quantity <= 0) {
                    continue;
                }
                if ($quantity > $line->remaining() + 0.0005) {
                    throw ValidationException::withMessages(["received.{$line->id}.quantity" => "{$line->variant->sku}: only ".StockLedger::qty($line->remaining())." {$line->unit_name} left to receive."]);
                }

                $batch = null;
                if ($line->variant->product->track_expiry) {
                    $batch = ! empty($input['batch_id'])
                        ? StockBatch::query()->where('variant_id', $line->variant_id)->find($input['batch_id'])
                        : (! empty($input['expiry_date']) ? StockBatch::resolve($line->variant, $input['batch_number'] ?? null, $input['expiry_date']) : null);
                    if (! $batch) {
                        throw ValidationException::withMessages(["received.{$line->id}.expiry_date" => "{$line->variant->sku} tracks expiry: enter the expiry date."]);
                    }
                }

                $unitCost = $line->netPrice() * ($gstInCost ? 1 + (float) $line->tax_rate / 100 : 1) / $line->unit_factor / ($rate > 0 ? $rate : 1);
                $rows[] = compact('line', 'quantity', 'batch', 'unitCost');
            }

            if (! $rows) {
                throw ValidationException::withMessages(['received' => 'Enter the quantity received for at least one item.']);
            }

            $receipt = GoodsReceipt::query()->create([
                'company_id' => $order->company_id, 'number' => DocumentNumber::next($order->company, 'GR'), 'purchase_order_id' => $order->id,
                'location_id' => $order->location_id, 'exchange_rate' => $rate, 'received_by' => $user->id,
            ] + array_intersect_key($meta, array_flip(['delivery_note', 'supplier_invoice', 'note', 'damage_note', 'photo_path'])));

            $total = 0.0;
            foreach ($rows as ['line' => $line, 'quantity' => $quantity, 'batch' => $batch, 'unitCost' => $unitCost]) {
                $base = round($quantity * $line->unit_factor, 3);
                $this->ledger->post('receipt', $receipt, $receipt->number, [new StockEntry($line->variant, $order->location_id, $base, $batch, $unitCost, true)]);
                $value = round($base * $unitCost, 2);
                $receipt->lines()->create([
                    'purchase_order_line_id' => $line->id, 'variant_id' => $line->variant_id, 'batch_id' => $batch?->id,
                    'quantity' => $quantity, 'base_quantity' => $base, 'unit_cost' => round($unitCost, 4), 'value' => $value,
                ]);
                $line->update(['quantity_received' => round((float) $line->quantity_received + $quantity, 3)]);
                $total += $value;
            }

            $receipt->update(['total_value' => round($total, 2)]);
            $order->load('lines');
            $order->update(['status' => $order->lines->every(fn ($l) => $l->remaining() <= 0) ? 'received' : 'partially_received']);

            return $receipt;
        });

        $order->refresh()->loadMissing('creator');
        $what = $order->status === 'received' ? 'in full' : 'in part';
        $this->logger->log(ActivityEvent::GoodsReceived, "Received {$receipt->number} on {$order->number} ({$what}), ".Money::format($receipt->total_value).' at cost.');

        if ($order->creator && ! $order->creator->is($user)) {
            $this->notifier->user($order->creator, "Goods received on {$order->number}", "{$user->name} received {$receipt->number} ({$what}).", 'purchasing', route('purchasing.receipts.show', $receipt), $order->company_id);
        }

        return $receipt;
    }
}
