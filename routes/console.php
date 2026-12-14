<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('model:prune')->dailyAt('02:10');
Schedule::command('notifications:prune')->dailyAt('02:20');
