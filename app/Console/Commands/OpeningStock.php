<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Modules\Activity\Support\ActivityLogger;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Inventory\Models\Location;
use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\Inventory\Models\StockBatch;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Support\AdjustmentService;
use App\Modules\Inventory\Support\DocumentNumber;
use App\Modules\Inventory\Support\StockLedger;
use App\Modules\Organization\Models\Company;
use App\Support\Enums\ActivityEvent;
use App\Support\Enums\Role;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('stock:opening
    {--company= : Company code, or "all" (default: the web store company)}
    {--location=WH : Location code to put the stock in}
    {--cartons=100 : Quantity per SKU in its largest unit (e.g. 100 cartons)}
    {--cost-ratio=0.6 : For SKUs without a cost: cost = price excl. GST x this}
    {--expiry-months=18 : Expiry of the opening batch for items that track expiry}
    {--user= : Email of the staff member recorded on the document (default: the first administrator)}
    {--dry-run : Show what would be added without saving}')]
#[Description('Add opening stock for every stock item that has none at a location, as one posted "Opening stock" adjustment per company')]
class OpeningStock extends Command
{
    public function handle(AdjustmentService $adjustments, ActivityLogger $logger): int
    {
        $cartons = (int) $this->option('cartons');
        $ratio = (float) $this->option('cost-ratio');
        $months = (int) $this->option('expiry-months');
        if ($cartons < 1 || $cartons > 10000 || $ratio <= 0 || $ratio > 1 || $months < 1) {
            $this->error('Use --cartons 1–10000, --cost-ratio above 0 up to 1 and --expiry-months of 1 or more.');

            return self::INVALID;
        }

        $code = $this->option('company') ?: config('store.company');
        $companies = Company::query()->where('active', true)->when($code !== 'all', fn ($q) => $q->where('code', $code))->get();
        $location = Location::query()->where('code', $this->option('location'))->first();
        $user = $this->option('user')
            ? User::query()->where('email', mb_strtolower($this->option('user')))->first()
            : User::query()->whereIn('id', DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                ->where('roles.name', Role::Administrator->value)->where('model_has_roles.model_type', User::class)->select('model_has_roles.model_id'))
                ->where('active', true)->orderBy('id')->first();

        if ($companies->isEmpty() || ! $location || ! $user) {
            $this->error(match (true) {
                $companies->isEmpty() => "No active company with code {$code}.",
                ! $location => "No location with code {$this->option('location')}.",
                default => 'No staff user found. Pass --user=email.',
            });

            return self::FAILURE;
        }

        foreach ($companies as $company) {
            if (! $location->servesCompany($company->id)) {
                $this->warn("{$company->name}: {$location->name} doesn't hold stock for this company, skipped.");

                continue;
            }

            $lines = $this->lines($company, $location, $cartons, $ratio);
            if ($lines === []) {
                $this->line("{$company->name}: every stock item already has stock at {$location->name}.");

                continue;
            }

            $this->table(['SKU', 'Product', 'Quantity', 'Unit cost'], array_map(fn ($l) => [
                $l['variant']->sku, $l['variant']->product->name, $l['label'], number_format($l['cost'], 2),
            ], $lines));

            if ($this->option('dry-run')) {
                $this->info("{$company->name}: ".count($lines).' SKUs would get opening stock (dry run, nothing saved).');

                continue;
            }

            $adjustment = DB::transaction(function () use ($company, $location, $lines, $user, $months, $adjustments) {
                $adjustment = StockAdjustment::query()->create([
                    'company_id' => $company->id, 'number' => DocumentNumber::next($company, 'ADJ'), 'location_id' => $location->id,
                    'reason' => 'opening', 'status' => 'pending', 'note' => 'Opening stock added with php artisan stock:opening.', 'total_value' => 0, 'created_by' => $user->id,
                ]);

                foreach ($lines as $line) {
                    $batch = $line['variant']->product->track_expiry
                        ? StockBatch::query()->firstOrCreate(
                            ['company_id' => $company->id, 'variant_id' => $line['variant']->id, 'batch_number' => 'OPEN-'.now()->format('Ymd')],
                            ['expiry_date' => now()->addMonths($months)->toDateString()],
                        )
                        : null;
                    $adjustment->lines()->create([
                        'variant_id' => $line['variant']->id, 'batch_id' => $batch?->id, 'quantity' => $line['quantity'],
                        'unit_cost' => $line['cost'], 'value' => round($line['quantity'] * $line['cost'], 2),
                    ]);
                }

                $adjustments->post($adjustment, $user, 'opening', array_column(array_map(fn ($l) => [$l['variant']->id, $l['cost']], $lines), 1, 0));

                return $adjustment->refresh();
            });

            $logger->log(ActivityEvent::AdjustmentCreated, "Posted opening stock {$adjustment->number} at {$location->name} (".count($lines).' SKUs).', [], $user, null, $company->id);
            $this->info("{$company->name}: {$adjustment->number} posted, ".count($lines).' SKUs, value $'.number_format((float) $adjustment->total_value, 2).'.');
        }

        return self::SUCCESS;
    }

    /**
     * Active stock items of the company with no stock at the location yet.
     *
     * @return list<array{variant: ProductVariant, quantity: float, cost: float, label: string}>
     */
    private function lines(Company $company, Location $location, int $cartons, float $ratio): array
    {
        $stocked = StockLevel::query()->where('location_id', $location->id)->where('quantity', '>', 0)->pluck('variant_id')->all();

        return ProductVariant::query()
            ->where('company_id', $company->id)
            ->whereNotIn('id', $stocked)
            ->whereHas('product', fn ($q) => $q->where('type', 'stock')->where('active', true))
            ->with(['product.units', 'product.taxCode'])
            ->orderBy('sku')
            ->get()
            ->map(function (ProductVariant $variant) use ($company, $cartons, $ratio) {
                $unit = $variant->product->units->sortByDesc('factor')->first();
                $factor = max(1, (int) ($unit->factor ?? 1));
                $cost = StockLedger::costOf($variant);

                if ($cost <= 0) {
                    // Costs exclude GST; prices may include it.
                    $price = (float) $variant->price;
                    if ($company->gst_registered && $company->prices_include_gst) {
                        $price /= 1 + (float) ($variant->product->taxCode->rate ?? 0) / 100;
                    }
                    $cost = round($price * $ratio, 4);
                }

                return [
                    'variant' => $variant,
                    'quantity' => (float) ($cartons * $factor),
                    'cost' => $cost,
                    'label' => $factor > 1 ? "{$cartons} × {$unit->name} ({$factor}) = ".($cartons * $factor) : (string) $cartons,
                ];
            })
            ->values()
            ->all();
    }
}
