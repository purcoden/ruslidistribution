<?php

namespace App\Console\Commands;

use App\Modules\Activity\Support\Notifier;
use App\Modules\Organization\Models\Company;
use App\Modules\Purchasing\Support\PurchaseSuggestions;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

#[Signature('stock:low-stock-digest')]
#[Description('Tell purchasing staff which items are below their minimum and not yet on order')]
class LowStockDigest extends Command
{
    public function handle(PurchaseSuggestions $suggestions, Notifier $notifier): int
    {
        foreach (Company::query()->where('active', true)->get() as $company) {
            $items = $suggestions->for($company->id);
            if ($items->isEmpty()) {
                continue;
            }

            $names = $items->map(fn ($s) => $s->variant->product->name)->unique()->values();
            $count = $items->count();
            $notifier->withPermission($company->id, 'purchasing.create', "{$count} ".Str::plural('item', $count)." below minimum · {$company->name}",
                self::list($names->all()).' '.($count === 1 ? 'needs' : 'need').' ordering. Already-ordered quantities are taken into account.',
                'stock', route('purchasing.suggestions.index'));
            $this->info("{$company->name}: {$count}");
        }

        return self::SUCCESS;
    }

    /**
     * @param  list<string>  $names
     */
    public static function list(array $names): string
    {
        $shown = array_slice($names, 0, 3);
        $rest = count($names) - count($shown);

        return $rest > 0 ? implode(', ', $shown)." and {$rest} more" : Str::replaceLast(', ', ' and ', implode(', ', $shown));
    }
}
