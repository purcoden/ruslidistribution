<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Notifications\DatabaseNotification;

#[Signature('notifications:prune {--days=60 : Hapus notifikasi yang sudah dibaca lebih lama dari ini}')]
#[Description('Hapus notifikasi lama yang sudah dibaca')]
class PruneNotifications extends Command
{
    public function handle(): int
    {
        $count = DatabaseNotification::query()->whereNotNull('read_at')->where('read_at', '<', now()->subDays((int) $this->option('days')))->delete();

        $this->info("{$count} notifikasi dihapus.");

        return self::SUCCESS;
    }
}
