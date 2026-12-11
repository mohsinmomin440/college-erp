<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Attendance\AttendanceService;
use Illuminate\Console\Command;

/** Roadmap 9.3: daily 01:00 — lock attendance sessions older than the edit window. */
final class LockAttendanceCommand extends Command
{
    /** @var string */
    protected $signature = 'attendance:lock';

    /** @var string */
    protected $description = 'Lock attendance sessions whose edit window has passed';

    public function handle(AttendanceService $attendance): int
    {
        $this->info('Locked '.$attendance->lockExpired().' session(s).');

        return self::SUCCESS;
    }
}
