<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('process:outbox')->everyMinute();
// Reconcile first so a paid order with a lost webhook is settled before the
// 30-minute reservation-expiry sweep can cancel it.
Schedule::command('payments:reconcile-stale')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('release:expired-reservations')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('queue:prune-failed')->daily();
Schedule::command('models:cleanup-staging --hours=3')->hourly()->withoutOverlapping();
