<?php

namespace App\Modules\Purchasing\Support;

use App\Models\User;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Inventory\Models\Location;
use App\Modules\Inventory\Models\StockBatch;
use App\Modules\Inventory\Support\DocumentNumber;
use App\Modules\Inventory\Support\StockEntry;
use App\Modules\Inventory\Support\StockLedger;
use App\Modules\Organization\Models\Company;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Purchasing\Models\SupplierReturn;
use App\Support\Enums\ActivityEvent;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SupplierReturnService
{
    public function __construct(private readonly StockLedger $ledger, private readonly ActivityLogger $logger) {}

    /**
     * Stock goes back to the supplier at average cost. The supplier's credit note is recorded in accounting later.
     *
     * @param  list<array{variant: ProductVariant, quantity: float, batch: ?StockBatch}>  $lines
     */
    public function create(Company $company, Supplier $supplier, Location $location, ?PurchaseOrder $order, string $reason, ?string $note, array $lines, User $user): SupplierReturn
    {
        if ($supplier->company_id !== $company->id) {
            throw ValidationException::withMessages(['supplier_id' => 'Choose a supplier of '.$company->name.'.']);
        }
        if (! $location->servesCompany($company->id)) {
            throw ValidationException::withMessages(['location_id' => "{$location->name} doesn't hold stock for {$company->name}."]);
        }
        if ($order && ($order->company_id !== $company->id || $order->supplier_id !== $supplier->id)) {
            throw ValidationException::withMessages(['purchase_order_id' => 'That order is from another supplier.']);
        }

        $return = DB::transaction(function () use ($company, $supplier, $location, $order, $reason, $note, $lines, $user) {
            $return = SupplierReturn::query()->create([
                'company_id' => $company->id, 'number' => DocumentNumber::next($company, 'RS'), 'supplier_id' => $supplier->id,
                'purchase_order_id' => $order?->id, 'location_id' => $location->id, 'reason' => $reason, 'note' => $note, 'created_by' => $user->id,
            ]);

            $total = 0.0;
            foreach ($lines as $line) {
                foreach ($this->ledger->post('supplier_return', $return, $return->number, [new StockEntry($line['variant'], $location->id, -abs($line['quantity']), $line['batch'])]) as $movement) {
                    $return->lines()->create([
                        'variant_id' => $movement->variant_id, 'batch_id' => $movement->batch_id, 'quantity' => -(float) $movement->quantity,
                        'unit_cost' => $movement->unit_cost, 'value' => -(float) $movement->value,
                    ]);
                    $total -= (float) $movement->value;
                }
            }

            $return->update(['total_value' => round($total, 2)]);

            return $return;
        });

        $this->logger->log(ActivityEvent::SupplierReturnPosted, "Returned {$return->number} to {$supplier->name} ({$return->reasonLabel()}), ".Money::format($return->total_value).' at cost.');

        return $return;
    }
}
