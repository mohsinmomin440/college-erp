<?php

declare(strict_types=1);

use App\Jobs\CheckAttendanceShortageJob;
use App\Jobs\DeactivateTcStudentsJob;
use App\Jobs\ExpireOnlinePaymentsJob;
use App\Jobs\PublishNoticesJob;
use App\Jobs\RecalculateFinesJob;
use App\Jobs\SendFeeRemindersJob;
use App\Services\System\SystemHealthService;
use Illuminate\Support\Facades\Schedule;

// Roadmap 9.3 schedule (times in config app.timezone).
Schedule::call(static fn () => app(SystemHealthService::class)->recordHeartbeat())->name('system:heartbeat')->everyMinute();
Schedule::command('attendance:lock')->dailyAt('01:00')->withoutOverlapping();
Schedule::job(new DeactivateTcStudentsJob)->dailyAt('01:30')->withoutOverlapping()->onOneServer();
Schedule::command('erp:backup')->dailyAt('02:00')->withoutOverlapping()->onOneServer();
Schedule::job(new CheckAttendanceShortageJob)->dailyAt('18:00');
Schedule::job(new RecalculateFinesJob)->dailyAt('00:30');
Schedule::job(new SendFeeRemindersJob)->dailyAt('08:00');
Schedule::job(new ExpireOnlinePaymentsJob)->everyFiveMinutes();
Schedule::job(new PublishNoticesJob)->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('exports:prune')->dailyAt('03:00')->withoutOverlapping();
