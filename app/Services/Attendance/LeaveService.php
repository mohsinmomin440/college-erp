<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Actions\Attendance\ApplyLeaveToAttendanceAction;
use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Enums\RoleName;
use App\Events\LeaveDecided;
use App\Exceptions\Domain\AttendanceException;
use App\Models\LeaveRequest;
use App\Models\Student;
use App\Models\User;
use App\Policies\TimetablePolicy;
use App\Services\Core\UploadService;
use App\Services\Dashboard\DashboardCache;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Student leave (Module 8): apply → pending → approve / reject (Faculty or
 * HOD of the student's department, or Admin) → notifications; an approved
 * leave turns the student's absences in the range into leave.
 */
final class LeaveService
{
    public function __construct(
        private readonly UploadService $uploads,
        private readonly ApplyLeaveToAttendanceAction $applyToAttendance,
    ) {}

    /**
     * @throws AttendanceException
     */
    public function apply(Student $student, Carbon $from, Carbon $to, LeaveType $type, string $reason, ?UploadedFile $attachment = null): LeaveRequest
    {
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->startOfDay();
        $backdate = (int) setting('leave.backdate_days', 7);

        if ($from->gt($to)) {
            throw new AttendanceException(__('The leave cannot end before it starts.'));
        }

        if ($from->lt(today()->subDays($backdate))) {
            throw new AttendanceException(__('Leave can be applied for at most :days days back.', ['days' => $backdate]));
        }

        $stored = null;

        try {
            return DB::transaction(function () use ($student, $from, $to, $type, $reason, $attachment, &$stored): LeaveRequest {
                Student::query()->whereKey($student->id)->lockForUpdate()->first(); // serialise overlapping applications

                $overlap = LeaveRequest::query()->where('student_id', $student->id)->whereIn('status', LeaveStatus::active())
                    ->whereDate('from_date', '<=', $to)->whereDate('to_date', '>=', $from)->exists();

                if ($overlap) {
                    throw new AttendanceException(__('You already have a pending or approved leave covering some of these dates.'));
                }

                $leave = LeaveRequest::query()->create([
                    'student_id' => $student->id,
                    'from_date' => $from->toDateString(),
                    'to_date' => $to->toDateString(),
                    'type' => $type,
                    'reason' => trim($reason),
                    'status' => LeaveStatus::Pending,
                ]);

                if ($attachment !== null) {
                    $stored = $this->uploads->store($attachment, 'leave/'.$leave->id, $leave);
                    $leave->forceFill(['attachment_id' => $stored->id])->save();
                }

                DashboardCache::invalidate('admin', 'hod');

                return $leave;
            });
        } catch (Throwable $e) {
            if ($stored !== null) {
                $this->uploads->deleteFiles($stored);
            }

            throw $e;
        }
    }

    /**
     * The student cancels while pending, or before the first day of an approved leave.
     *
     * @throws AttendanceException
     */
    public function cancel(LeaveRequest $leave): LeaveRequest
    {
        return DB::transaction(function () use ($leave): LeaveRequest {
            /** @var LeaveRequest $leave */
            $leave = LeaveRequest::query()->whereKey($leave->getKey())->lockForUpdate()->firstOrFail();
            $allowed = $leave->status === LeaveStatus::Pending
                || ($leave->status === LeaveStatus::Approved && today()->lt($leave->from_date));

            if (! $allowed) {
                throw new AttendanceException('Only a pending leave, or an approved one that has not started, can be cancelled.');
            }

            $leave->forceFill(['status' => LeaveStatus::Cancelled])->save();
            DashboardCache::invalidate('admin', 'hod');

            return $leave;
        });
    }

    /**
     * Approve or reject a pending leave. Rejection needs remarks.
     *
     * @throws AttendanceException
     */
    public function decide(LeaveRequest $leave, bool $approve, User $approver, ?string $remarks = null): LeaveRequest
    {
        if (! $approve && trim((string) $remarks) === '') {
            throw new AttendanceException('Give a reason when rejecting a leave.');
        }

        return DB::transaction(function () use ($leave, $approve, $approver, $remarks): LeaveRequest {
            /** @var LeaveRequest $leave */
            $leave = LeaveRequest::query()->with('student')->whereKey($leave->getKey())->lockForUpdate()->firstOrFail();

            if ($leave->status !== LeaveStatus::Pending) {
                throw new AttendanceException('This leave is already '.strtolower($leave->status->label()).'.');
            }

            if (! $this->canDecide($approver, $leave->student)) {
                throw new AttendanceException('Only faculty or the HOD of the student\'s department, or an Admin, can decide this leave.');
            }

            $leave->forceFill([
                'status' => $approve ? LeaveStatus::Approved : LeaveStatus::Rejected,
                'decided_by' => $approver->id,
                'decided_at' => now(),
                'decision_remarks' => $remarks !== null && trim($remarks) !== '' ? trim($remarks) : null,
            ])->save();

            if ($approve) {
                $this->applyToAttendance->execute($leave);
            }

            LeaveDecided::dispatch($leave);
            DashboardCache::invalidate('admin', 'hod');

            return $leave;
        });
    }

    /** Roadmap Module 8: the approver must be in the student's department (Admin: any). */
    public function canDecide(User $approver, Student $student): bool
    {
        if (! $approver->can('leave.approve')) {
            return false;
        }

        if ($approver->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])) {
            return true;
        }

        $department = $student->course()->value('department_id');

        return $approver->faculty()->value('department_id') === $department
            || in_array($department, TimetablePolicy::hodDepartmentIds($approver), true);
    }
}
