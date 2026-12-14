<?php

namespace App\Console\Commands;

use App\Modules\Audit\Models\ActivityLog;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('activity:prune {--days= : Umur maksimal log (bawaan config activity.retention_days)}')]
#[Description('Buang log aktivitas yang lebih tua dari masa simpan')]
class PruneActivityLogs extends Command
{
    public function handle(): int
    {
        $days = (int) ($this->option('days') ?: config('activity.retention_days'));
        $count = ActivityLog::query()->where('created_at', '<', now()->subDays($days))->delete();

        $this->info("{$count} log aktivitas dibuang.");

        return self::SUCCESS;
    }
}
