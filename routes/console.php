<?php

use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;

Schedule::command('model:prune')->dailyAt('02:10');
Schedule::command('notifications:prune')->dailyAt('02:20');
Schedule::command('stock:low-stock-digest')->dailyAt('06:40');
Schedule::command('stock:expiry-digest')->weeklyOn(1, '06:50');

// Spreadsheets uploaded for an import that was never confirmed.
Schedule::call(function () {
    $disk = Storage::disk('local');
    foreach ($disk->allFiles('imports') as $file) {
        if ($disk->lastModified($file) < now()->subDay()->getTimestamp()) {
            $disk->delete($file);
        }
    }
})->name('imports:prune')->dailyAt('02:30');
