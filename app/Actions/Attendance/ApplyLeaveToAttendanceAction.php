<?php

declare(strict_types=1);

namespace App\Actions\Attendance;

use App\Enums\AttendanceStatus;
use App\Models\AttendanceRecord;
use App\Models\LeaveRequest;
use App\Services\Attendance\AttendanceService;

/**
 * Module 8: once a leave is approved, the student's existing "absent" records
 * in its date range become "leave" — also in locked sessions — each logged in
 * attendance_overrides as a system change (changed_by = null).
 */
final class ApplyLeaveToAttendanceAction
{
    public function __construct(private readonly AttendanceService $attendance) {}

    /** @return int records changed */
    public function execute(LeaveRequest $leave): int
    {
        $records = AttendanceRecord::query()
            ->where('student_id', $leave->student_id)->where('status', AttendanceStatus::Absent)
            ->whereHas('session', fn ($q) => $q->whereDate('date', '>=', $leave->from_date)->whereDate('date', '<=', $leave->to_date))
            ->get();

        foreach ($records as $record) {
            $this->attendance->override($record, AttendanceStatus::Leave, 'Approved leave #'.$leave->id, null);
        }

        return $records->count();
    }
}
