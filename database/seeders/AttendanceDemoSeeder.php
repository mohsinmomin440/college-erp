<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\AttendanceStatus;
use App\Enums\LeaveType;
use App\Enums\SessionStatus;
use App\Enums\StudentStatus;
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
use Illuminate\Support\Facades\DB;

/**
 * Non-production demo: weekly timetable across all 4 divisions built via
 * TimetableService, 6 weeks (42 days) of submitted attendance with realistic
 * variance (~15% below 75% shortage), and one pending leave of the demo
 * student. Runs once via fast bulk inserts.
 */
class AttendanceDemoSeeder extends Seeder
{
    public function run(TimetableService $timetable, AttendanceService $attendance, LeaveService $leaves): void
    {
        if (app()->isProduction() || TimetableEntry::query()->exists()) {
            return;
        }

        $divisions = Division::query()->orderBy('id')->get();
        $periods = Period::query()->where('is_break', false)->orderBy('start_time')->get()->values();
        $rooms = Room::query()->where('is_active', true)->orderBy('name')->pluck('id')->values();

        if ($divisions->isEmpty() || $periods->isEmpty()) {
            return;
        }

        $allocationsByDiv = SubjectAllocation::query()
            ->with('subject')
            ->get()
            ->groupBy('division_id');

        foreach ($divisions as $divIndex => $division) {
            $allocations = $allocationsByDiv->get($division->id, collect())->values();
            $room = $rooms->get($divIndex % max(1, $rooms->count()));

            foreach ($allocations as $i => $allocation) {
                $offsets = $divIndex === 0 ? [0, 2, 4] : [$divIndex % 2, ($divIndex % 2) + 3];

                foreach ($offsets as $offset) {
                    $day = (($i + $offset) % 6) + 1;
                    $period = $periods[($i + $divIndex) % $periods->count()];

                    try {
                        $timetable->save(null, [
                            'division_id' => $division->id,
                            'day_of_week' => $day,
                            'period_id' => $period->id,
                            'subject_allocation_id' => $allocation->id,
                            'room_id' => $allocation->batch_id === null ? $room : null,
                        ]);
                    } catch (DomainException) {
                        // slot taken: skip
                    }
                }
            }
        }

        $entriesByDay = TimetableEntry::query()
            ->with(['allocation', 'period', 'faculty.user'])
            ->get()
            ->groupBy(fn (TimetableEntry $e): int => $e->day_of_week->value);

        /** @var array<int, list<int>> $rosterByDiv */
        $rosterByDiv = [];
        $enrolledStudents = Student::query()
            ->whereIn('status', [StudentStatus::Active, StudentStatus::Detained])
            ->orderBy('enrollment_no')
            ->get(['id', 'division_id']);

        foreach ($enrolledStudents as $student) {
            if ($student->division_id !== null) {
                $rosterByDiv[(int) $student->division_id][] = (int) $student->id;
            }
        }

        /** @var array<int, list<int>> $rosterByBatch */
        $rosterByBatch = [];
        $batchMemberships = DB::table('student_batches as sb')
            ->join('students as s', 's.id', '=', 'sb.student_id')
            ->whereIn('s.status', [StudentStatus::Active->value, StudentStatus::Detained->value])
            ->whereNull('s.deleted_at')
            ->orderBy('s.enrollment_no')
            ->get(['sb.batch_id', 'sb.student_id']);

        foreach ($batchMemberships as $row) {
            $rosterByBatch[(int) $row->batch_id][] = (int) $row->student_id;
        }

        $now = now();
        $lockCutoff = $now->copy()->subHours((int) config('attendance.lock_after_hours', 24));
        $sessionRows = [];
        $sessionMeta = [];
        $seenKeys = [];

        // 6 weeks (42 days) up to yesterday with realistic variance (~15% shortage < 75%).
        for ($date = today()->subDays(42); $date->lt(today()); $date = $date->copy()->addDay()) {
            $weekday = Weekday::fromDate($date);

            if ($weekday === null || $attendance->dayBlocker($date) !== null) {
                continue;
            }

            $dateStr = $date->toDateString();
            $submittedAt = $date->copy()->setTime(10, 0);
            $createdAt = $date->copy()->setTime(9, 0)->toDateTimeString();
            $isLocked = $submittedAt->lte($lockCutoff);
            $lockedAt = $isLocked ? $date->copy()->setTime(23, 0)->toDateTimeString() : null;

            foreach ($entriesByDay->get($weekday->value, collect()) as $entry) {
                $batchId = $entry->allocation->batch_id;
                $uniqueKey = $entry->subject_allocation_id.':'.$entry->division_id.':'.($batchId ?? 0).':'.$dateStr.':'.$entry->period_id;

                if (isset($seenKeys[$uniqueKey])) {
                    continue;
                }

                $seenKeys[$uniqueKey] = true;

                $sessionRows[] = [
                    'timetable_entry_id' => $entry->id,
                    'subject_allocation_id' => $entry->subject_allocation_id,
                    'division_id' => $entry->division_id,
                    'batch_id' => $batchId,
                    'date' => $dateStr,
                    'period_id' => $entry->period_id,
                    'marked_by' => $entry->allocation->faculty_id,
                    'status' => ($isLocked ? SessionStatus::Locked : SessionStatus::Open)->value,
                    'submitted_at' => $submittedAt->toDateTimeString(),
                    'locked_at' => $lockedAt,
                    'is_extra' => 0,
                    'topic' => null,
                    'created_at' => $createdAt,
                    'updated_at' => $now->toDateTimeString(),
                ];

                $sessionMeta[] = [
                    'division_id' => $entry->division_id,
                    'batch_id' => $batchId,
                ];
            }
        }

        if ($sessionRows !== []) {
            DB::transaction(function () use ($sessionRows, $sessionMeta, $rosterByDiv, $rosterByBatch, $now): void {
                $startId = (int) (DB::table('attendance_sessions')->max('id') ?? 0);

                foreach (array_chunk($sessionRows, 250) as $chunk) {
                    DB::table('attendance_sessions')->insert($chunk);
                }

                $insertedIds = DB::table('attendance_sessions')
                    ->where('id', '>', $startId)
                    ->orderBy('id')
                    ->pluck('id')
                    ->map(static fn (mixed $id): int => (int) $id)
                    ->values()
                    ->all();

                $recordRows = [];
                $nowStr = $now->toDateTimeString();

                foreach ($insertedIds as $sessionIdx => $sessionId) {
                    $meta = $sessionMeta[$sessionIdx];
                    $roster = $meta['batch_id'] !== null
                        ? ($rosterByBatch[$meta['batch_id']] ?? [])
                        : ($rosterByDiv[$meta['division_id']] ?? []);

                    foreach ($roster as $idx => $studentId) {
                        $isShortageStudent = $idx > 0 && ($idx % 7) === 1;
                        $slot = $idx + $sessionIdx;
                        $absent = $isShortageStudent
                            ? ($slot % 10) < 4 // ~60% attendance (< 75%)
                            : ($slot % 10) === 0; // ~90% attendance

                        $recordRows[] = [
                            'session_id' => $sessionId,
                            'student_id' => $studentId,
                            'status' => ($absent ? AttendanceStatus::Absent : AttendanceStatus::Present)->value,
                            'remarks' => null,
                            'via_qr' => 0,
                            'created_at' => $nowStr,
                            'updated_at' => $nowStr,
                        ];

                        if (count($recordRows) >= 1500) {
                            DB::table('attendance_records')->insert($recordRows);
                            $recordRows = [];
                        }
                    }
                }

                if ($recordRows !== []) {
                    DB::table('attendance_records')->insert($recordRows);
                }
            });
        }

        $attendance->lockExpired();

        $student = Student::query()->whereHas('user', fn ($q) => $q->where('email', 'student@demo.test'))->first();

        if ($student !== null) {
            $leaves->apply($student, Carbon::tomorrow(), Carbon::tomorrow()->addDay(), LeaveType::Medical, 'Doctor appointment and rest');
        }
    }
}
