<?php

namespace App\Modules\Inventory\Support;

use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Inventory\Models\BatchLevel;
use App\Modules\Inventory\Models\StockBatch;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Models\StockMovement;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The only writer of stock. Every change becomes an append-only movement that keeps its cost,
 * quantities never go below zero, and stock received at a cost updates the moving average (in AUD).
 */
final class StockLedger
{
    /**
     * @param  list<StockEntry>  $entries
     * @return list<StockMovement>
     */
    public function post(string $type, Model $document, string $number, array $entries): array
    {
        return DB::transaction(function () use ($type, $document, $number, $entries) {
            $movements = [];

            foreach ($entries as $entry) {
                foreach ($this->split($entry) as $part) {
                    $movements[] = $this->apply($type, $document, $number, $part);
                }
            }
            StockAlerts::afterMovement($entries);

            return $movements;
        });
    }

    /**
     * Adds a cost (e.g. freight that arrived after the goods) to the stock on hand of a SKU: the average
     * cost rises by amount / quantity on hand. Recorded as a "cost" movement with no quantity.
     * Returns null when nothing is on hand to carry the cost.
     */
    public function revalue(ProductVariant $variant, int $locationId, float $amount, Model $document, string $number, ?string $note = null): ?StockMovement
    {
        return DB::transaction(function () use ($variant, $locationId, $amount, $document, $number, $note) {
            $variant = ProductVariant::query()->whereKey($variant->id)->lockForUpdate()->firstOrFail();
            $onHand = (float) StockLevel::query()->where('variant_id', $variant->id)->sum('quantity');

            if ($onHand <= 0 || round($amount, 2) == 0) {
                return null;
            }

            $variant->average_cost = round(self::costOf($variant) + $amount / $onHand, 4);
            $variant->save();

            return StockMovement::query()->create([
                'company_id' => $variant->company_id,
                'location_id' => $locationId,
                'variant_id' => $variant->id,
                'type' => 'cost',
                'quantity' => 0,
                'unit_cost' => $variant->average_cost,
                'value' => round($amount, 2),
                'balance_after' => (float) StockLevel::query()->where('variant_id', $variant->id)->where('location_id', $locationId)->value('quantity'),
                'document_type' => $document->getMorphClass(),
                'document_id' => $document->getKey(),
                'document_number' => $number,
                'note' => $note,
                'user_id' => auth()->id(),
            ]);
        });
    }

    /**
     * Current average cost of a SKU, falling back to its starting cost.
     */
    public static function costOf(ProductVariant $variant): float
    {
        return (float) ($variant->average_cost ?? $variant->initial_cost ?? 0);
    }

    /**
     * Stock leaving a batch-tracked SKU without a chosen batch is taken first-expiry-first.
     *
     * @return list<StockEntry>
     */
    private function split(StockEntry $entry): array
    {
        $product = $entry->variant->product()->first(['id', 'type', 'track_expiry']);

        if ($product->type !== 'stock') {
            throw ValidationException::withMessages(['stock' => "{$entry->variant->sku} is a service and has no stock."]);
        }

        $tracked = $product->track_expiry;

        if (! $tracked) {
            return [$entry->batch ? new StockEntry($entry->variant, $entry->locationId, $entry->quantity, null, $entry->unitCost, $entry->updatesAverage, $entry->note) : $entry];
        }

        if ($entry->batch || $entry->quantity > 0) {
            if (! $entry->batch) {
                throw ValidationException::withMessages(['stock' => "{$entry->variant->sku} tracks expiry: enter the batch or expiry date."]);
            }

            return [$entry];
        }

        $needed = -$entry->quantity;
        $parts = [];
        $levels = BatchLevel::query()->where('location_id', $entry->locationId)->where('quantity', '>', 0)
            ->whereHas('batch', fn ($q) => $q->where('variant_id', $entry->variant->id))
            ->with('batch')->get()
            ->sortBy(fn (BatchLevel $l) => [$l->batch->expiry_date?->timestamp ?? PHP_INT_MAX, $l->batch_id]);

        foreach ($levels as $level) {
            if ($needed <= 0) {
                break;
            }
            $take = min($needed, (float) $level->quantity);
            $parts[] = new StockEntry($entry->variant, $entry->locationId, -$take, $level->batch, null, false, $entry->note);
            $needed = round($needed - $take, 3);
        }

        if ($needed > 0) {
            // Let apply() report the shortage with the usual message.
            $parts[] = new StockEntry($entry->variant, $entry->locationId, -$needed, null, null, false, $entry->note);
        }

        return $parts;
    }

    private function apply(string $type, Model $document, string $number, StockEntry $entry): StockMovement
    {
        $quantity = round($entry->quantity, 3);
        $variant = ProductVariant::query()->whereKey($entry->variant->id)->lockForUpdate()->firstOrFail();
        $level = $this->lockedLevel($variant, $entry->locationId);
        $batchLevel = $entry->batch ? $this->lockedBatchLevel($entry->batch, $entry->locationId) : null;

        if ($quantity < 0) {
            $available = (float) ($batchLevel ?? $level)->quantity;

            if ($available + $quantity < -0.0005) {
                $what = $entry->batch ? "batch {$entry->batch->batch_number} of {$variant->sku}" : $variant->sku;
                throw ValidationException::withMessages(['stock' => "Not enough stock of {$what}: ".self::qty($available).' available, '.self::qty(-$quantity).' needed.']);
            }
        }

        $average = self::costOf($variant);

        if ($quantity > 0 && $entry->updatesAverage && $entry->unitCost !== null) {
            $unitCost = $entry->unitCost;
            $onHand = max(0.0, (float) StockLevel::query()->where('variant_id', $variant->id)->sum('quantity'));
            $variant->average_cost = round($onHand > 0 ? ($onHand * $average + $quantity * $unitCost) / ($onHand + $quantity) : $unitCost, 4);
            $variant->save();
        } elseif ($quantity > 0) {
            $unitCost = $entry->unitCost ?? $average;
            if ($variant->average_cost === null) {
                $variant->average_cost = round($unitCost, 4);
                $variant->save();
            }
        } else {
            $unitCost = $average;
        }

        $level->quantity = round((float) $level->quantity + $quantity, 3);
        $level->save();

        if ($batchLevel) {
            $batchLevel->quantity = round((float) $batchLevel->quantity + $quantity, 3);
            $batchLevel->save();
        }

        return StockMovement::query()->create([
            'company_id' => $variant->company_id,
            'location_id' => $entry->locationId,
            'variant_id' => $variant->id,
            'batch_id' => $entry->batch?->id,
            'type' => $type,
            'quantity' => $quantity,
            'unit_cost' => round($unitCost, 4),
            'value' => round($quantity * $unitCost, 2),
            'balance_after' => $level->quantity,
            'document_type' => $document->getMorphClass(),
            'document_id' => $document->getKey(),
            'document_number' => $number,
            'note' => $entry->note,
            'user_id' => auth()->id(),
        ]);
    }

    private function lockedLevel(ProductVariant $variant, int $locationId): StockLevel
    {
        $key = ['location_id' => $locationId, 'variant_id' => $variant->id];
        DB::table('stock_levels')->insertOrIgnore($key + ['company_id' => $variant->company_id, 'quantity' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return StockLevel::query()->where($key)->lockForUpdate()->firstOrFail();
    }

    private function lockedBatchLevel(StockBatch $batch, int $locationId): BatchLevel
    {
        $key = ['batch_id' => $batch->id, 'location_id' => $locationId];
        DB::table('batch_levels')->insertOrIgnore($key + ['quantity' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return BatchLevel::query()->where($key)->lockForUpdate()->firstOrFail();
    }

    /**
     * Quantity without trailing zeros: 12, 2.5, 0.125.
     */
    public static function qty(float|string|null $value): string
    {
        $formatted = number_format((float) $value, 3, '.', ',');

        return rtrim(rtrim($formatted, '0'), '.');
    }
}
