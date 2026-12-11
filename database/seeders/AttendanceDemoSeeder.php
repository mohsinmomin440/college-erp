<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\LeaveType;
use App\Enums\Weekday;
use App\Exceptions\Domain\DomainException;
use App\Models\Division;
use App\Models\Period;
use App\Models\Room;
use App\Models\Student;
use App\Models\SubjectAllocation;
use App\Models\TimetableEntry;
use App\Services\Attendance\AttendanceService;
use App\Services\Attendance\LeaveService;
use App\Services\Timetable\TimetableService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Non-production demo for Phase 3: a weekly timetable for BCA Sem 1 · A built
 * through TimetableService (so it obeys the conflict rules), two weeks of
 * submitted attendance, and one pending leave of the demo student. Runs once.
 */
class AttendanceDemoSeeder extends Seeder
{
    public function run(TimetableService $timetable, AttendanceService $attendance, LeaveService $leaves): void
    {
        if (app()->isProduction() || TimetableEntry::query()->exists()) {
            return;
        }

        $division = Division::query()->whereHas('course', fn ($q) => $q->where('code', 'BCA'))
            ->whereHas('semester', fn ($q) => $q->where('number', 1))->where('name', 'A')->first();
        $periods = Period::query()->where('is_break', false)->orderBy('start_time')->get()->values();

        if ($division === null || $periods->isEmpty()) {
            return;
        }

        $allocations = SubjectAllocation::query()->with('subject')->where('division_id', $division->id)->get()->values();
        $room = Room::query()->where('is_active', true)->orderBy('name')->value('id');

        // Each allocation gets three lectures a week, spread over the days.
        foreach ($allocations as $i => $allocation) {
            foreach ([0, 2, 4] as $offset) {
                $day = (($i + $offset) % 6) + 1;
                $period = $periods[$i % $periods->count()]; // one fixed period per subject: no clashes

                try {
                    $timetable->save(null, ['division_id' => $division->id, 'day_of_week' => $day, 'period_id' => $period->id,
                        'subject_allocation_id' => $allocation->id, 'room_id' => $allocation->batch_id === null ? $room : null]);
                } catch (DomainException) {
                    // slot taken: skip, the demo does not need every lecture
                }
            }
        }

        // Two weeks of attendance up to yesterday; every fifth student-lecture absent.
        $counter = 0;

        for ($date = today()->subDays(14); $date->lt(today()); $date = $date->copy()->addDay()) {
            if ($attendance->dayBlocker($date) !== null || Weekday::fromDate($date) === null) {
                continue;
            }

            foreach (TimetableEntry::query()->with(['allocation', 'period', 'faculty.user'])->where('division_id', $division->id)->on($date)->get() as $entry) {
                $session = $attendance->open($entry->allocation, $date, $entry->period, $entry->faculty, $entry);
                $statuses = [];

                foreach ($attendance->roster($session) as $student) {
                    $statuses[$student->id] = ++$counter % 5 === 0 ? 'absent' : 'present';
                }

                $attendance->submit($session, $statuses, $entry->faculty->user);
                $session->forceFill(['created_at' => $date->copy()->setTime(9, 0)])->save(); // so the edit window reflects the lecture date
            }
        }

        $attendance->lockExpired();

        $student = Student::query()->whereHas('user', fn ($q) => $q->where('email', 'student@demo.test'))->first();

        if ($student !== null) {
            $leaves->apply($student, Carbon::tomorrow(), Carbon::tomorrow()->addDay(), LeaveType::Medical, 'Doctor appointment and rest');
        }

    }
}
