<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('quotations:expire')->dailyAt('00:10')->onOneServer();

Schedule::command('campaigns:dispatch')->everyMinute()->withoutOverlapping(5)->onOneServer();
Schedule::command('retention:scan')->dailyAt('06:20')->onOneServer();
Schedule::command('notifications:prune')->weeklyOn(0, '03:15')->onOneServer();
Schedule::command('documents:expiring')->dailyAt('06:40')->onOneServer();
Schedule::command('activity:prune')->monthlyOn(1, '03:40')->onOneServer();
Schedule::command('leads:overdue')->hourly()->onOneServer();

Schedule::command('currency:sync')->dailyAt('07:05')->onOneServer();

Schedule::command('recruitment:purge')->dailyAt('03:50')->onOneServer();
