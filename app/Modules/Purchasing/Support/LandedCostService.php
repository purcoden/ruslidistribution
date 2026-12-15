<?php

namespace App\Modules\Purchasing\Support;

use App\Models\User;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Support\DocumentNumber;
use App\Modules\Inventory\Support\StockLedger;
use App\Modules\Purchasing\Models\GoodsReceiptLine;
use App\Modules\Purchasing\Models\LandedCost;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Support\Enums\ActivityEvent;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class LandedCostService
{
    public function __construct(private readonly StockLedger $ledger, private readonly ActivityLogger $logger) {}

    /**
     * Shares import costs over everything received on the order so far and raises the average cost of the
     * stock still on hand. The share of stock already sold is kept as "unapplied" for cost of sales later.
     *
     * @param  list<array{type: string, description: ?string, currency: string, exchange_rate: float, amount: float}>  $charges
     */
    public function post(PurchaseOrder $order, string $method, array $charges, float $importGst, ?string $note, User $user): LandedCost
    {
        $cost = DB::transaction(function () use ($order, $method, $charges, $importGst, $note, $user) {
            $order = PurchaseOrder::query()->whereKey($order->id)->lockForUpdate()->with('company')->firstOrFail();
            $lines = GoodsReceiptLine::query()->whereHas('receipt', fn ($q) => $q->where('purchase_order_id', $order->id))->with('variant')->lockForUpdate()->get();

            if ($lines->isEmpty()) {
                throw ValidationException::withMessages(['order' => 'Receive goods on this order before adding import costs.']);
            }

            $charges = array_map(fn ($c) => $c + ['amount_aud' => round($c['currency'] === 'AUD' ? $c['amount'] : $c['amount'] / max($c['exchange_rate'], 0.000001), 2)], $charges);
            $total = round(array_sum(array_column($charges, 'amount_aud')), 2);
            $bases = $this->bases($lines, $method);

            $cost = LandedCost::query()->create([
                'company_id' => $order->company_id, 'number' => DocumentNumber::next($order->company, 'LC'), 'purchase_order_id' => $order->id,
                'method' => $method, 'total_aud' => $total, 'import_gst' => round($importGst, 2), 'note' => $note, 'created_by' => $user->id,
            ]);
            $cost->lines()->createMany(array_map(fn ($c) => [
                'type' => $c['type'], 'description' => $c['description'], 'currency' => $c['currency'],
                'exchange_rate' => $c['currency'] === 'AUD' ? 1 : $c['exchange_rate'], 'amount' => $c['amount'], 'amount_aud' => $c['amount_aud'],
            ], $charges));

            $shares = $this->share($total, $bases);
            $received = $lines->groupBy('variant_id')->map(fn ($g) => (float) $g->sum('base_quantity'));
            $onHand = StockLevel::query()->whereIn('variant_id', $received->keys())->groupBy('variant_id')->selectRaw('variant_id, SUM(quantity) as qty')->pluck('qty', 'variant_id');
            $applied = [];

            foreach ($lines as $line) {
                $amount = $shares[$line->id];
                $ratio = min(1.0, max(0.0, (float) ($onHand[$line->variant_id] ?? 0)) / max($received[$line->variant_id], 0.001));
                $part = round($amount * $ratio, 2);
                $cost->allocations()->create([
                    'goods_receipt_line_id' => $line->id, 'variant_id' => $line->variant_id, 'basis' => $bases[$line->id],
                    'amount' => $amount, 'applied' => $part, 'unapplied' => round($amount - $part, 2),
                ]);
                $line->update(['landed_cost' => round((float) $line->landed_cost + $amount, 2)]);
                $applied[$line->variant_id] = ($applied[$line->variant_id] ?? 0) + $part;
            }

            foreach ($applied as $variantId => $amount) {
                $this->ledger->revalue($lines->firstWhere('variant_id', $variantId)->variant, $order->location_id, $amount, $cost, $cost->number, 'Import costs on '.$order->number);
            }

            return $cost;
        });

        $this->logger->log(ActivityEvent::LandedCostPosted, "Added import costs {$cost->number} to {$order->number}: ".Money::format($cost->total_aud)
            .' shared '.strtolower(LandedCost::METHODS[$method]).($cost->import_gst > 0 ? ', import GST '.Money::format($cost->import_gst).' kept separate.' : '.'));

        return $cost;
    }

    /**
     * @param  Collection<int, GoodsReceiptLine>  $lines
     * @return array<int, float> receipt line id => basis
     */
    private function bases(Collection $lines, string $method): array
    {
        $bases = [];

        foreach ($lines as $line) {
            $v = $line->variant;
            $bases[$line->id] = round(match ($method) {
                'quantity' => (float) $line->base_quantity,
                'weight' => (float) $line->base_quantity * (float) $v->weight_kg,
                'volume' => (float) $line->base_quantity * (float) $v->length_cm * (float) $v->width_cm * (float) $v->height_cm / 1_000_000,
                default => (float) $line->value,
            }, 4);
        }

        if (array_sum($bases) <= 0) {
            $what = ['weight' => 'weights', 'volume' => 'sizes', 'value' => 'values'][$method] ?? 'quantities';
            throw ValidationException::withMessages(['method' => "The received items have no {$what}. Add them on the products or share the costs another way."]);
        }

        if (in_array($method, ['weight', 'volume'], true) && in_array(0.0, $bases, true)) {
            $missing = $lines->filter(fn ($l) => $bases[$l->id] == 0)->map(fn ($l) => $l->variant->sku)->unique()->join(', ');
            throw ValidationException::withMessages(['method' => "Add the {$method} of {$missing}, or share the costs another way."]);
        }

        return $bases;
    }

    /**
     * Splits the total in proportion to the bases; the last line takes the rounding difference.
     *
     * @param  array<int, float>  $bases
     * @return array<int, float>
     */
    private function share(float $total, array $bases): array
    {
        $sum = array_sum($bases);
        $shares = [];
        $left = $total;
        $keys = array_keys($bases);

        foreach ($keys as $i => $id) {
            $shares[$id] = $i === count($keys) - 1 ? round($left, 2) : round($total * $bases[$id] / $sum, 2);
            $left -= $shares[$id];
        }

        return $shares;
    }
}
