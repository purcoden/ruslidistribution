<?php

namespace App\Console\Commands;

use App\Modules\Activity\Support\Notifier;
use App\Modules\Inventory\Models\BatchLevel;
use App\Modules\Organization\Models\Company;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

#[Signature('stock:expiry-digest {--days=30}')]
#[Description('Tell warehouse and purchasing staff which batches in stock expire soon or have expired')]
class ExpiryDigest extends Command
{
    public function handle(Notifier $notifier): int
    {
        $days = max(1, (int) $this->option('days'));

        foreach (Company::query()->where('active', true)->get() as $company) {
            $levels = BatchLevel::query()->where('quantity', '>', 0)
                ->whereHas('batch', fn ($q) => $q->where('company_id', $company->id)->whereNotNull('expiry_date')->whereDate('expiry_date', '<=', today()->addDays($days)))
                ->with('batch.variant.product')->get();
            if ($levels->isEmpty()) {
                continue;
            }

            $expired = $levels->filter(fn ($l) => $l->batch->expiry_date->isPast())->count();
            $count = $levels->count();
            $names = $levels->sortBy(fn ($l) => $l->batch->expiry_date)->map(fn ($l) => $l->batch->variant->product->name)->unique()->values();

            $notifier->withPermission($company->id, ['stock.update', 'purchasing.create'],
                "{$count} ".Str::plural('batch', $count)." expiring within {$days} days · {$company->name}",
                LowStockDigest::list($names->all()).'.'.($expired ? " {$expired} already expired." : ''),
                'stock', route('stock.expiry', ['days' => $days]));
            $this->info("{$company->name}: {$count}");
        }

        return self::SUCCESS;
    }
}
