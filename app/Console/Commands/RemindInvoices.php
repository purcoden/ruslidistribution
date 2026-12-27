<?php

namespace App\Console\Commands;

use App\Modules\Organization\Models\Company;
use App\Modules\Sales\Support\CustomerMail;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('invoices:remind')]
#[Description('Email customers about invoices that are due soon or overdue')]
class RemindInvoices extends Command
{
    public function handle(): int
    {
        foreach (Company::query()->where('active', true)->get() as $company) {
            $this->line("{$company->name}: ".rescue(fn () => CustomerMail::remind($company), 'failed, see the log').' reminded');
        }

        return self::SUCCESS;
    }
}
