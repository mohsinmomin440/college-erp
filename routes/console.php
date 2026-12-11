<?php

declare(strict_types=1);

use App\Jobs\CheckAttendanceShortageJob;
use Illuminate\Support\Facades\Schedule;

// Roadmap 9.3 schedule (times in config app.timezone).
Schedule::command('attendance:lock')->dailyAt('01:00')->withoutOverlapping();
Schedule::job(new CheckAttendanceShortageJob)->dailyAt('18:00');
