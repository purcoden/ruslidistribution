<?php

namespace App\Console\Commands;

use App\Modules\Inventory\Support\StockAlerts;
use App\Modules\Organization\Models\Company;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('stock:check-limits')]
#[Description('Email staff about items that ran out, dropped below their minimum or went over their maximum')]
class CheckStockLimits extends Command
{
    public function handle(StockAlerts $alerts): int
    {
        foreach (Company::query()->where('active', true)->get() as $company) {
            $this->line("{$company->name}: ".rescue(fn () => $alerts->check($company), 'failed, see the log').' reported');
        }

        return self::SUCCESS;
    }
}
