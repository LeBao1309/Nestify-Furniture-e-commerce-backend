<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('process:outbox')->everyMinute();
Schedule::command('release:expired-reservations')->everyFiveMinutes();
Schedule::command('queue:prune-failed')->daily();
Schedule::command('models:cleanup-staging --hours=3')->hourly()->withoutOverlapping();
