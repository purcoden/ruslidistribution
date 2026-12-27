<?php

namespace App\Console\Commands;

use App\Modules\Organization\Models\Company;
use App\Modules\Store\Support\NewProducts;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('store:announce-products')]
#[Description('Email customers who agreed to news about products that are new in the web store')]
class AnnounceProducts extends Command
{
    public function handle(): int
    {
        foreach (Company::query()->where('active', true)->get() as $company) {
            $this->line("{$company->name}: ".rescue(fn () => NewProducts::announce($company), 'failed, see the log').' customers mailed');
        }

        return self::SUCCESS;
    }
}
