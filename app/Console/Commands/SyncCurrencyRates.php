<?php

namespace App\Console\Commands;

use App\Modules\Settings\Support\CurrencyRateSync;
use Illuminate\Console\Command;

class SyncCurrencyRates extends Command
{
    protected $signature = 'currency:sync';

    protected $description = 'Perbarui kurs mata uang (Rupiah per 1 unit) yang berstatus otomatis';

    public function handle(CurrencyRateSync $sync): int
    {
        $result = $sync->run();

        if ($result['error'] !== null) {
            $this->error($result['error']);

            return self::FAILURE;
        }

        $this->info('Kurs diperbarui: '.($result['updated'] === [] ? '-' : implode(', ', $result['updated'])).' (sumber '.($result['source'] ?? '-').')');
        $result['skipped'] !== [] && $this->warn('Tidak ada kurs untuk: '.implode(', ', $result['skipped']));

        return self::SUCCESS;
    }
}
