<?php

namespace App\Modules\Inventory\Support;

use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Activity\Support\Notifier;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Inventory\Models\Location;
use App\Modules\Inventory\Models\StockBatch;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Organization\Models\Company;
use App\Support\Enums\ActivityEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class TransferService
{
    public function __construct(
        private readonly StockLedger $ledger,
        private readonly ActivityLogger $logger,
        private readonly Notifier $notifier,
    ) {}

    /**
     * @param  list<array{variant: ProductVariant, quantity: float, batch: ?StockBatch}>  $lines
     */
    public function saveDraft(Company $company, ?StockTransfer $transfer, Location $from, Location $to, ?string $note, array $lines): StockTransfer
    {
        if ($from->is($to)) {
            throw ValidationException::withMessages(['to_location_id' => 'Choose two different locations.']);
        }

        foreach ([$from, $to] as $location) {
            if (! $location->servesCompany($company->id)) {
                throw ValidationException::withMessages(['from_location_id' => "{$location->name} doesn't hold stock for {$company->name}."]);
            }
        }

        if ($transfer && $transfer->status !== 'draft') {
            throw ValidationException::withMessages(['transfer' => 'Only draft transfers can be changed.']);
        }

        $transfer = DB::transaction(function () use ($company, $transfer, $from, $to, $note, $lines) {
            $transfer ??= new StockTransfer(['company_id' => $company->id, 'number' => DocumentNumber::next($company, 'TR'), 'status' => 'draft', 'created_by' => auth()->id()]);
            $transfer->fill(['from_location_id' => $from->id, 'to_location_id' => $to->id, 'note' => $note])->save();
            $transfer->lines()->delete();
            $transfer->lines()->createMany(array_map(fn ($l) => ['variant_id' => $l['variant']->id, 'batch_id' => $l['batch']?->id, 'quantity' => $l['quantity']], $lines));

            return $transfer;
        });

        $wasNew = $transfer->wasRecentlyCreated;
        $this->logger->log(ActivityEvent::TransferCreated,
            ($wasNew ? 'Created' : 'Updated')." transfer {$transfer->number}: {$from->name} → {$to->name}, ".count($lines).' '.str('line')->plural(count($lines)).'.');

        return $transfer;
    }

    /**
     * Stock leaves the origin. Lines without a batch of an expiry-tracked SKU are split per batch (first expiry first),
     * so the same batches arrive at the destination.
     */
    public function send(StockTransfer $transfer): void
    {
        DB::transaction(function () use ($transfer) {
            $transfer = StockTransfer::query()->whereKey($transfer->id)->lockForUpdate()->firstOrFail();
            $this->assertStatus($transfer, 'draft', 'sent');
            $transfer->load('lines.variant');

            foreach ($transfer->lines as $line) {
                $movements = $this->ledger->post('transfer_out', $transfer, $transfer->number, [
                    new StockEntry($line->variant, $transfer->from_location_id, -(float) $line->quantity, $line->batch_id ? $line->batch()->first() : null),
                ]);

                $first = array_shift($movements);
                $line->update(['batch_id' => $first->batch_id, 'quantity' => -(float) $first->quantity, 'unit_cost' => $first->unit_cost]);

                foreach ($movements as $movement) {
                    $transfer->lines()->create(['variant_id' => $line->variant_id, 'batch_id' => $movement->batch_id, 'quantity' => -(float) $movement->quantity, 'unit_cost' => $movement->unit_cost, 'note' => $line->note]);
                }
            }

            $transfer->update(['status' => 'sent', 'sent_at' => now(), 'sent_by' => auth()->id()]);
        });

        $transfer->refresh()->load(['from', 'to']);
        $this->logger->log(ActivityEvent::TransferSent, "Sent transfer {$transfer->number} from {$transfer->from->name} to {$transfer->to->name}.");
        $this->notifier->withPermission($transfer->company_id, 'stock.update', "Transfer {$transfer->number} is on its way",
            "From {$transfer->from->name} to {$transfer->to->name}. Receive it when it arrives.", 'stock', route('stock.transfers.show', $transfer));
    }

    /**
     * Stock arrives at the destination. Quantities short of what was sent are recorded as differences.
     *
     * @param  array<int, float|string>  $received  line id => quantity received
     */
    public function receive(StockTransfer $transfer, array $received, ?string $note): void
    {
        $short = DB::transaction(function () use ($transfer, $received, $note) {
            $transfer = StockTransfer::query()->whereKey($transfer->id)->lockForUpdate()->firstOrFail();
            $this->assertStatus($transfer, 'sent', 'received');
            $transfer->load('lines.variant', 'lines.batch');
            $short = [];

            foreach ($transfer->lines as $line) {
                $quantity = round((float) ($received[$line->id] ?? $line->quantity), 3);

                if ($quantity < 0 || $quantity > (float) $line->quantity) {
                    throw ValidationException::withMessages(["received.{$line->id}" => "{$line->variant->sku}: receive between 0 and ".StockLedger::qty($line->quantity).'.']);
                }

                if ($quantity > 0) {
                    $this->ledger->post('transfer_in', $transfer, $transfer->number, [
                        new StockEntry($line->variant, $transfer->to_location_id, $quantity, $line->batch, (float) $line->unit_cost),
                    ]);
                }

                if ($quantity < (float) $line->quantity) {
                    $short[] = $line->variant->sku.' '.StockLedger::qty((float) $line->quantity - $quantity);
                }

                $line->update(['quantity_received' => $quantity]);
            }

            $transfer->update(['status' => 'received', 'received_at' => now(), 'received_by' => auth()->id(),
                'note' => trim(implode("\n", array_filter([$transfer->note, $note ? 'On receipt: '.$note : null]))) ?: null]);

            return $short;
        });

        $transfer->refresh()->load(['from', 'to']);
        $this->logger->log(ActivityEvent::TransferReceived, "Received transfer {$transfer->number} at {$transfer->to->name}".($short ? '. Short: '.implode(', ', $short) : ' in full').'.');

        if ($short) {
            $this->notifier->administratorsOf($transfer->company_id, "Transfer {$transfer->number} arrived short",
                'Missing: '.implode(', ', $short).'.', 'stock', route('stock.transfers.show', $transfer));
        }
    }

    public function cancel(StockTransfer $transfer): void
    {
        DB::transaction(function () use ($transfer) {
            $locked = StockTransfer::query()->whereKey($transfer->id)->lockForUpdate()->firstOrFail();
            $this->assertStatus($locked, 'draft', 'cancelled');
            $locked->update(['status' => 'cancelled']);
        });

        $this->logger->log(ActivityEvent::TransferCancelled, "Cancelled transfer {$transfer->number}.");
    }

    private function assertStatus(StockTransfer $transfer, string $expected, string $to): void
    {
        if ($transfer->status !== $expected) {
            throw ValidationException::withMessages(['transfer' => "Transfer {$transfer->number} is {$transfer->statusLabel()} and can't be marked ".StockTransfer::STATUSES[$to][0].'.']);
        }
    }
}
