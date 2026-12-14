<?php

namespace App\Console\Commands;

use App\Modules\Analytics\Support\RetentionScanner;
use App\Support\CompanyContext;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('retention:scan')]
#[Description('Buat task follow-up untuk customer yang kontraknya segera berakhir atau lama tidak order')]
class ScanRetention extends Command
{
    public function handle(RetentionScanner $scanner, CompanyContext $context): int
    {
        $this->info($scanner->scanAll($context).' task retensi dibuat.');

        return self::SUCCESS;
    }
}
