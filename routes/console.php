<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('reports:usage')->dailyAt('06:00');
Schedule::command('bookings:send-reminders')->hourly();
// Every five minutes, so a no-show is freed at most 20 minutes after the start.
Schedule::command('bookings:release-no-shows')->everyFiveMinutes()->withoutOverlapping();
