<?php

namespace App\Modules\Inventory\Support;

use App\Modules\Inventory\Jobs\CheckStockLimits;
use App\Modules\Inventory\Mail\StockAlertMail;
use App\Modules\Inventory\Models\VariantLocation;
use App\Modules\Organization\Models\Company;
use App\Support\Mail\EmailSettings;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Emails staff when an item runs out, drops below its minimum or goes over its maximum. Each item is reported once per
 * change for the worse: the last thing reported is kept with its limits and cleared when stock is back in range.
 */
final class StockAlerts
{
    /**
     * After stock moved: look at the limits once the change is saved, if any of these items has them.
     *
     * @param  list<StockEntry>  $entries
     */
    public static function afterMovement(array $entries): void
    {
        $companies = VariantLocation::query()->whereIn('variant_id', array_unique(array_map(fn (StockEntry $e) => $e->variant->id, $entries)))
            ->where(fn ($q) => $q->where('min_quantity', '>', 0)->orWhereNotNull('max_quantity'))->distinct()->pluck('company_id');
        foreach ($companies as $companyId) {
            self::queue((int) $companyId);
        }
    }

    public static function queue(int $companyId): void
    {
        // A failing queue or mail server must never undo a sale or a receipt.
        DB::afterCommit(fn () => rescue(fn () => dispatch(new CheckStockLimits($companyId))));
    }

    /** @return int how many items were reported */
    public function check(Company $company): int
    {
        $settings = EmailSettings::for($company);
        // Nobody to tell: leave the state alone, so everything is reported once there is.
        if (! $settings->on('stock') || ($to = $settings->staffRecipients()) === []) {
            return 0;
        }

        $rows = $this->rows($company);
        $changed = $rows->filter(fn ($r) => $r->state !== $r->alerted);
        $report = $changed->filter(fn ($r) => $r->state !== null && ! ($r->state === 'low' && $r->alerted === 'out'))
            ->sortBy(fn ($r) => [array_search($r->state, ['out', 'low', 'over'], true), $r->name])->values();

        if ($report->isNotEmpty()) {
            Mail::to($to)->send(new StockAlertMail($company, $report));
        }
        foreach ($changed->groupBy(fn ($r) => (string) $r->state) as $state => $group) {
            foreach ($group->pluck('id')->chunk(500) as $ids) {
                VariantLocation::query()->whereIn('id', $ids)->toBase()->update(['alerted' => $state ?: null]);
            }
        }

        return $report->count();
    }

    /**
     * Every item with limits: name, sku, unit, location, on_hand, min, max, state now and state last reported.
     *
     * @return Collection<int, object>
     */
    public function rows(Company $company): Collection
    {
        return VariantLocation::query()->where('company_id', $company->id)
            ->where(fn ($q) => $q->where('min_quantity', '>', 0)->orWhereNotNull('max_quantity')->orWhereNotNull('alerted'))
            ->whereHas('variant.product', fn ($q) => $q->where('active', true)->where('type', 'stock'))
            ->whereHas('location', fn ($q) => $q->where('active', true))
            ->with(['variant.product.units', 'location:id,name'])
            ->addSelect(['on_hand' => DB::table('stock_levels')->select('quantity')->whereColumn('variant_id', 'variant_locations.variant_id')->whereColumn('location_id', 'variant_locations.location_id')->limit(1)])
            ->get()
            ->map(fn (VariantLocation $l) => (object) [
                'id' => $l->id, 'variant_id' => $l->variant_id,
                'name' => $l->variant->product->name.($l->variant->options ? ' · '.implode(' / ', $l->variant->options) : ''),
                'sku' => $l->variant->sku, 'unit' => $l->variant->product->units->first()?->name ?? 'units', 'location' => $l->location->name,
                'on_hand' => (float) $l->on_hand, 'min' => $l->min_quantity !== null ? (float) $l->min_quantity : null, 'max' => $l->max_quantity !== null ? (float) $l->max_quantity : null,
                'state' => VariantLocation::state((float) $l->on_hand, $l->min_quantity, $l->max_quantity), 'alerted' => $l->alerted,
            ]);
    }
}
