<?php

namespace App\Console\Commands;

use App\Modules\Sales\Support\OnlinePayments;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('payments:sync')]
#[Description('Check card and PayPal payments whose customer closed the page before coming back')]
class SyncOnlinePayments extends Command
{
    public function handle(OnlinePayments $payments): int
    {
        $this->line($payments->sweep().' checked');

        return self::SUCCESS;
    }
}
