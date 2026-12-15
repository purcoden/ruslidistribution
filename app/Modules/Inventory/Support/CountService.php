<?php

namespace App\Modules\Inventory\Support;

use App\Models\User;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Activity\Support\Notifier;
use App\Modules\Catalog\Models\ProductCategory;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Inventory\Models\BatchLevel;
use App\Modules\Inventory\Models\Location;
use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\Inventory\Models\StockBatch;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\StockCountLine;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Organization\Models\Company;
use App\Support\Enums\ActivityEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CountService
{
    public function __construct(
        private readonly AdjustmentService $adjustments,
        private readonly ActivityLogger $logger,
        private readonly Notifier $notifier,
    ) {}

    public function start(Company $company, Location $location, ?ProductCategory $category, bool $opening, ?string $note): StockCount
    {
        if (! $location->servesCompany($company->id)) {
            throw ValidationException::withMessages(['location_id' => "{$location->name} doesn't hold stock for {$company->name}."]);
        }

        $count = DB::transaction(fn () => StockCount::query()->create([
            'company_id' => $company->id, 'number' => DocumentNumber::next($company, 'SC'), 'location_id' => $location->id,
            'category_id' => $category?->id, 'opening' => $opening, 'note' => $note, 'created_by' => auth()->id(),
        ]));

        $this->logger->log(ActivityEvent::CountStarted, 'Started '.($opening ? 'opening stock count' : 'stock count')." {$count->number} at {$location->name}".($category ? " ({$category->name})" : '').'.');

        return $count;
    }

    /**
     * Records a counted quantity. The system quantity is captured now, so sales or receipts after this moment
     * don't distort the difference. "add" adds to an earlier count of the same item (scanning one by one).
     */
    public function record(StockCount $count, ProductVariant $variant, ?StockBatch $batch, float $quantity, bool $add, User $user): StockCountLine
    {
        return DB::transaction(function () use ($count, $variant, $batch, $quantity, $add, $user) {
            $count = StockCount::query()->whereKey($count->id)->lockForUpdate()->firstOrFail();
            $this->assertStatus($count, ['counting']);
            $variant->loadMissing('product');

            if ($variant->product->type !== 'stock') {
                throw ValidationException::withMessages(['variant_id' => "{$variant->sku} is a service and has no stock."]);
            }

            if ($count->category_id && ! in_array($variant->product->category_id, $this->categoryIds($count), true)) {
                throw ValidationException::withMessages(['variant_id' => "{$variant->sku} isn't in the category being counted."]);
            }

            if ($variant->product->track_expiry && ! $batch) {
                throw ValidationException::withMessages(['expiry_date' => "{$variant->sku} tracks expiry. Enter the expiry date or batch."]);
            }

            $batch = $variant->product->track_expiry ? $batch : null;
            $line = $count->lines()->where('variant_id', $variant->id)->where('batch_id', $batch?->id)->first()
                ?? new StockCountLine(['variant_id' => $variant->id, 'batch_id' => $batch?->id, 'counted_quantity' => 0]);

            $counted = round(($add ? (float) $line->counted_quantity : 0) + $quantity, 3);
            if ($counted < 0 || $counted > 999999) {
                throw ValidationException::withMessages(['quantity' => 'The counted quantity must be between 0 and 999,999.']);
            }

            $line->fill([
                'system_quantity' => $this->systemQuantity($count->location_id, $variant, $batch),
                'counted_quantity' => $counted,
                'counted_by' => $user->id,
                'counted_at' => now(),
            ]);
            $count->lines()->save($line);

            return $line;
        });
    }

    public function removeLine(StockCount $count, StockCountLine $line): void
    {
        $this->assertStatus($count, ['counting']);
        abort_unless($line->count_id === $count->id, 404);
        $line->delete();
    }

    public function submit(StockCount $count): void
    {
        $this->assertStatus($count, ['counting']);

        if (! $count->lines()->exists()) {
            throw ValidationException::withMessages(['count' => 'Count at least one item before submitting.']);
        }

        $count->update(['status' => 'submitted', 'submitted_at' => now()]);
        $this->logger->log(ActivityEvent::CountSubmitted, "Submitted stock count {$count->number} for approval.");
        $this->notifier->withPermission($count->company_id, 'stock.approve', "Stock count {$count->number} needs approval",
            'Review the differences and approve to update the stock.', 'stock', route('stock.counts.show', $count));
    }

    public function reopen(StockCount $count): void
    {
        $this->assertStatus($count, ['submitted']);
        $count->update(['status' => 'counting', 'submitted_at' => null]);
        $this->logger->log(ActivityEvent::CountSubmitted, "Sent stock count {$count->number} back for counting.");
    }

    /**
     * Turns the differences into a posted adjustment. Opening counts bring stock in at each SKU's starting cost.
     * Items that weren't counted are left as they are.
     */
    public function approve(StockCount $count, User $user): ?StockAdjustment
    {
        $adjustment = DB::transaction(function () use ($count, $user) {
            $count = StockCount::query()->whereKey($count->id)->lockForUpdate()->firstOrFail();
            $this->assertStatus($count, ['submitted']);
            $lines = $count->lines()->with('variant')->get()->filter(fn (StockCountLine $l) => $l->difference() != 0);
            $adjustment = null;

            if ($lines->isNotEmpty()) {
                $company = $count->company()->firstOrFail();
                $adjustment = StockAdjustment::query()->create([
                    'company_id' => $count->company_id, 'number' => DocumentNumber::next($company, 'ADJ'), 'location_id' => $count->location_id,
                    'reason' => $count->opening ? 'opening' : 'count', 'status' => 'pending', 'stock_count_id' => $count->id,
                    'note' => "From stock count {$count->number}.", 'created_by' => $user->id,
                ]);
                $adjustment->lines()->createMany($lines->map(fn (StockCountLine $l) => [
                    'variant_id' => $l->variant_id, 'batch_id' => $l->batch_id, 'quantity' => $l->difference(),
                ])->values()->all());

                $costs = $count->opening
                    ? $lines->mapWithKeys(fn (StockCountLine $l) => [$l->variant_id => (float) ($l->variant->initial_cost ?? $l->variant->average_cost ?? 0)])->all()
                    : [];
                $this->adjustments->post($adjustment, $user, $count->opening ? 'opening' : 'count', $costs);
            }

            $count->update(['status' => 'approved', 'decided_by' => $user->id, 'decided_at' => now(), 'adjustment_id' => $adjustment?->id]);

            return $adjustment;
        });

        $this->logger->log(ActivityEvent::CountApproved, "Approved stock count {$count->number}".($adjustment ? "; stock updated by {$adjustment->number}." : ' with no differences.'));

        return $adjustment;
    }

    public function cancel(StockCount $count): void
    {
        $this->assertStatus($count, ['counting', 'submitted']);
        $count->update(['status' => 'cancelled']);
        $this->logger->log(ActivityEvent::CountCancelled, "Cancelled stock count {$count->number}.");
    }

    private function systemQuantity(int $locationId, ProductVariant $variant, ?StockBatch $batch): float
    {
        return (float) ($batch
            ? BatchLevel::query()->where('batch_id', $batch->id)->where('location_id', $locationId)->value('quantity')
            : StockLevel::query()->where('variant_id', $variant->id)->where('location_id', $locationId)->value('quantity'));
    }

    /**
     * @return list<int> the counted category and its subcategories
     */
    public function categoryIds(StockCount $count): array
    {
        if (! $count->category_id) {
            return [];
        }

        return ProductCategory::query()->where('id', $count->category_id)->orWhere('parent_id', $count->category_id)->pluck('id')->all();
    }

    /**
     * @param  list<string>  $allowed
     */
    private function assertStatus(StockCount $count, array $allowed): void
    {
        if (! in_array($count->status, $allowed, true)) {
            throw ValidationException::withMessages(['count' => "Stock count {$count->number} is {$count->statusLabel()}."]);
        }
    }
}
