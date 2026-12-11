<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\AttendanceSession;
use App\Models\User;

/**
 * Attendance (roadmap 5.2 / 5.5): only the allocated faculty or the assigned
 * substitute marks; HOD (own department) and Admin override locked sessions;
 * viewing follows AttendanceSession::scopeVisibleTo.
 */
final class AttendanceSessionPolicy
{
    public function view(User $actor, AttendanceSession $session): bool
    {
        return $actor->canAny(['attendance.view', 'attendance.mark', 'attendance.override'])
            && AttendanceSession::query()->visibleTo($actor)->whereKey($session->getKey())->exists();
    }

    public function mark(User $actor, AttendanceSession $session): bool
    {
        if (! $actor->can('attendance.mark')) {
            return false;
        }

        $facultyId = $actor->faculty()->value('id');

        return $facultyId !== null && ($session->marked_by === $facultyId || $session->allocation()->value('faculty_id') === $facultyId);
    }

    public function override(User $actor, AttendanceSession $session): bool
    {
        if (! $actor->can('attendance.override')) {
            return false;
        }

        if ($actor->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])) {
            return true;
        }

        return in_array($session->division()->firstOrFail()->course()->value('department_id'), TimetablePolicy::hodDepartmentIds($actor), true);
    }
}
