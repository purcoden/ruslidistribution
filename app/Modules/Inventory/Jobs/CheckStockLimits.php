<?php

namespace App\Modules\Inventory\Jobs;

use App\Modules\Inventory\Support\StockAlerts;
use App\Modules\Organization\Models\Company;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Looks at a company's stock limits after stock moved. Waits a little, so a busy counter gives one email, not twenty.
 */
class CheckStockLimits implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 300;

    public int $uniqueFor = 3600;

    public function __construct(public readonly int $companyId)
    {
        $this->delay(now()->addMinutes(5));
    }

    public function uniqueId(): string
    {
        return (string) $this->companyId;
    }

    public function handle(StockAlerts $alerts): void
    {
        $company = Company::query()->where('active', true)->find($this->companyId);
        if ($company) {
            $alerts->check($company);
        }
    }
}
