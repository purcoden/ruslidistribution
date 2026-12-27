<?php

use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;

Schedule::command('model:prune')->dailyAt('02:10');
Schedule::command('notifications:prune')->dailyAt('02:20');
Schedule::command('stock:low-stock-digest')->dailyAt('06:40');
// Emails: the queue is worked off here, so the scheduler is the only process a server needs.
Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')->everyMinute()->withoutOverlapping(5)->runInBackground();
// Card and PayPal payments of people who closed the page before coming back to the shop.
Schedule::command('payments:sync')->everyMinute()->withoutOverlapping(5)->runInBackground();
Schedule::command('stock:check-limits')->dailyAt('06:30');
Schedule::command('invoices:remind')->dailyAt('09:10');
Schedule::command('store:announce-products')->dailyAt('10:20');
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
