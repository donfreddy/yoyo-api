<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('ridex:dispatch-tick')->everyMinute()->withoutOverlapping();
Schedule::command('ridex:remind-expiring-documents')->dailyAt(config('ridex.documents.reminder_time'))->withoutOverlapping();
Schedule::command('ridex:send-push-campaigns')->everyMinute()->withoutOverlapping();
Schedule::command('sanctum:prune-expired --hours=24')->daily();
