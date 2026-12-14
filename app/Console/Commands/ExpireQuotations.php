<?php

namespace App\Console\Commands;

use App\Modules\Quotations\Models\Quotation;
use App\Support\CompanyContext;
use App\Support\Enums\QuotationStatus;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('quotations:expire')]
#[Description('Tandai quotation approved/terkirim yang lewat tanggal berlaku sebagai kedaluwarsa')]
class ExpireQuotations extends Command
{
    public function handle(CompanyContext $context): int
    {
        $count = $context->unscoped(fn () => Quotation::query()
            ->whereIn('status', [QuotationStatus::Approved->value, QuotationStatus::Sent->value])
            ->where('valid_until', '<', now()->toDateString())
            ->update(['status' => QuotationStatus::Expired->value]));

        $this->info("{$count} quotation kedaluwarsa.");

        return self::SUCCESS;
    }
}
