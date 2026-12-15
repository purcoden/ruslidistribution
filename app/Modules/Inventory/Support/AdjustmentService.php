<?php

namespace App\Modules\Inventory\Support;

use App\Models\User;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Activity\Support\Notifier;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Inventory\Models\Location;
use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\Inventory\Models\StockBatch;
use App\Modules\Organization\Models\Company;
use App\Support\CompanyAccess;
use App\Support\Enums\ActivityEvent;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AdjustmentService
{
    public function __construct(
        private readonly StockLedger $ledger,
        private readonly ActivityLogger $logger,
        private readonly Notifier $notifier,
        private readonly CompanyAccess $access,
    ) {}

    /**
     * Records an adjustment. It is posted at once, unless its value is above the company's approval limit
     * and the person can't approve adjustments themselves.
     *
     * @param  list<array{variant: ProductVariant, quantity: float, batch: ?StockBatch}>  $lines
     */
    public function create(Company $company, Location $location, string $reason, ?string $note, array $lines, User $user): StockAdjustment
    {
        if (! $location->servesCompany($company->id)) {
            throw ValidationException::withMessages(['location_id' => "{$location->name} doesn't hold stock for {$company->name}."]);
        }

        $value = array_sum(array_map(fn ($l) => abs($l['quantity']) * StockLedger::costOf($l['variant']), $lines));
        $pending = ApprovalLimit::needsApproval($company->adjustment_approval_limit, $value)
            && ! $this->access->can($user, 'stock.approve', $company->id);

        $adjustment = DB::transaction(function () use ($company, $location, $reason, $note, $lines, $user, $value, $pending) {
            $adjustment = StockAdjustment::query()->create([
                'company_id' => $company->id, 'number' => DocumentNumber::next($company, 'ADJ'), 'location_id' => $location->id,
                'reason' => $reason, 'status' => 'pending', 'note' => $note, 'total_value' => round($value, 2), 'created_by' => $user->id,
            ]);
            $adjustment->lines()->createMany(array_map(fn ($l) => [
                'variant_id' => $l['variant']->id, 'batch_id' => $l['batch']?->id, 'quantity' => $l['quantity'],
                'unit_cost' => StockLedger::costOf($l['variant']), 'value' => round($l['quantity'] * StockLedger::costOf($l['variant']), 2),
            ], $lines));

            if (! $pending) {
                $this->post($adjustment, $user);
            }

            return $adjustment;
        });

        $summary = "{$adjustment->number} at {$location->name} ({$adjustment->reasonLabel()}, ".count($lines).' '.str('line')->plural(count($lines)).')';

        if ($pending) {
            $this->logger->log(ActivityEvent::AdjustmentCreated, "Proposed adjustment {$summary}, waiting for approval.");
            $this->notifier->withPermission($company->id, 'stock.approve', "Adjustment {$adjustment->number} needs approval",
                "{$user->name}: {$adjustment->reasonLabel()} at {$location->name}, ".Money::format($value).'.', 'stock', route('stock.adjustments.show', $adjustment));
        } else {
            $this->logger->log(ActivityEvent::AdjustmentCreated, "Posted adjustment {$summary}.");
        }

        return $adjustment->refresh();
    }

    public function approve(StockAdjustment $adjustment, User $user): void
    {
        DB::transaction(function () use ($adjustment, $user) {
            $locked = StockAdjustment::query()->whereKey($adjustment->id)->lockForUpdate()->firstOrFail();
            $this->assertPending($locked);
            $this->post($locked, $user);
        });

        $adjustment->loadMissing('creator');
        $this->logger->log(ActivityEvent::AdjustmentApproved, "Approved adjustment {$adjustment->number}.");
        $adjustment->creator && ! $adjustment->creator->is($user) && $this->notifier->user($adjustment->creator, "Adjustment {$adjustment->number} approved",
            'The stock has been updated.', 'stock', route('stock.adjustments.show', $adjustment), $adjustment->company_id);
    }

    public function reject(StockAdjustment $adjustment, User $user, ?string $note): void
    {
        DB::transaction(function () use ($adjustment, $user, $note) {
            $locked = StockAdjustment::query()->whereKey($adjustment->id)->lockForUpdate()->firstOrFail();
            $this->assertPending($locked);
            $locked->update(['status' => 'rejected', 'decided_by' => $user->id, 'decided_at' => now(), 'decision_note' => $note]);
        });

        $adjustment->loadMissing('creator');
        $this->logger->log(ActivityEvent::AdjustmentRejected, "Rejected adjustment {$adjustment->number}".($note ? ": {$note}" : '.'));
        $adjustment->creator && ! $adjustment->creator->is($user) && $this->notifier->user($adjustment->creator, "Adjustment {$adjustment->number} rejected",
            $note ?: 'The stock was not changed.', 'stock', route('stock.adjustments.show', $adjustment), $adjustment->company_id);
    }

    /**
     * Posts the lines to the ledger and stores the cost each line actually moved at.
     *
     * @param  array<int, float>  $costs  variant id => unit cost for stock coming in (opening stock)
     */
    public function post(StockAdjustment $adjustment, User $user, string $type = 'adjustment', array $costs = []): void
    {
        $adjustment->load('lines.variant', 'lines.batch');
        $total = 0.0;

        foreach ($adjustment->lines as $line) {
            $cost = $line->quantity > 0 ? ($costs[$line->variant_id] ?? null) : null;
            $movements = $this->ledger->post($type, $adjustment, $adjustment->number, [
                new StockEntry($line->variant, $adjustment->location_id, (float) $line->quantity, $line->batch, $cost, $cost !== null),
            ]);
            $value = array_sum(array_map(fn ($m) => (float) $m->value, $movements));
            $line->update(['value' => round($value, 2), 'unit_cost' => $movements[0]->unit_cost]);
            $total += abs($value);
        }

        $adjustment->update(['status' => 'posted', 'total_value' => round($total, 2), 'decided_by' => $user->id, 'decided_at' => now()]);
    }

    private function assertPending(StockAdjustment $adjustment): void
    {
        if ($adjustment->status !== 'pending') {
            throw ValidationException::withMessages(['adjustment' => "Adjustment {$adjustment->number} is already {$adjustment->statusLabel()}."]);
        }
    }
}
