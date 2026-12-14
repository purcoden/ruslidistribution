<?php

namespace App\Console\Commands;

use App\Modules\Campaigns\Support\CampaignDispatcher;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('campaigns:dispatch')]
#[Description('Lepas penerima campaign terjadwal ke antrean sesuai kuota harian dan batas per menit')]
class DispatchCampaigns extends Command
{
    public function handle(CampaignDispatcher $dispatcher): int
    {
        $count = $dispatcher->run();

        $this->info("{$count} pesan dilepas ke antrean.");

        return self::SUCCESS;
    }
}
