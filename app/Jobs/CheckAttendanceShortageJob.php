<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\AcademicYear;
use App\Models\AttendanceAlertLog;
use App\Models\Student;
use App\Models\Subject;
use App\Notifications\AttendanceShortageNotification;
use App\Services\Attendance\AttendanceReportService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Roadmap Module 7 / 9.3 (daily 18:00): for active students, subject-wise %
 * over the current academic year; below attendance.min_percent and no alert
 * for that student + subject within attendance.alert_cooldown_days → notify
 * the student and primary parent, and log it. The HOD sees the same rows (and
 * the warning band) on the shortage report.
 */
final class CheckAttendanceShortageJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function handle(AttendanceReportService $reports): void
    {
        $year = AcademicYear::current();

        if ($year === null) {
            return;
        }

        $minimum = (float) setting('attendance.min_percent', 75);
        $cooldown = now()->subDays((int) setting('attendance.alert_cooldown_days', 7));
        $rows = $reports->shortages(null, null, $year->start_date, today(), includeWarnings: false);

        if ($rows->isEmpty()) {
            return;
        }

        $recent = AttendanceAlertLog::query()->where('sent_at', '>', $cooldown)
            ->get(['student_id', 'subject_id'])->map(fn (AttendanceAlertLog $l): string => $l->student_id.'-'.$l->subject_id)->flip();
        $students = Student::query()->with(['user', 'guardians' => fn ($q) => $q->wherePivot('is_primary', true)->with('user')])
            ->whereIn('id', $rows->pluck('student_id'))->get()->keyBy('id');
        $subjects = Subject::query()->whereIn('id', $rows->pluck('subject_id'))->get()->keyBy('id');

        foreach ($rows as $row) {
            $student = $students->get($row['student_id']);
            $subject = $subjects->get($row['subject_id']);

            if ($student === null || $subject === null || $recent->has($row['student_id'].'-'.$row['subject_id'])) {
                continue;
            }

            $notification = new AttendanceShortageNotification($student, $subject, $row['percent'], $minimum);
            $student->user->notify($notification);
            $student->guardians->first()?->user?->notify($notification);

            AttendanceAlertLog::query()->create([
                'student_id' => $student->id, 'subject_id' => $subject->id, 'percent' => $row['percent'],
                'sent_at' => now(), 'channel' => $student->user->email !== null ? 'mail+database' : 'database',
            ]);
        }
    }
}
