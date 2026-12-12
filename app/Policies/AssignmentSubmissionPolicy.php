<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\AssignmentSubmission;
use App\Models\User;

/**
 * Submission file download policy (Phase 6B §4.2):
 * owner student, linked parent (assignments.view), allocated faculty,
 * HOD of the subject's department, or Admin/Super Admin.
 */
final class AssignmentSubmissionPolicy
{
    public function download(User $actor, AssignmentSubmission $submission): bool
    {
        $submission->loadMissing([
            'student:id,user_id',
            'assignment.allocation.faculty:id,user_id',
            'assignment.allocation.subject.course:id,department_id',
        ]);

        if ($actor->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])) {
            return true;
        }

        if ($actor->can('assignments.manage')
            && $submission->assignment->allocation->faculty->user_id === $actor->getKey()) {
            return true;
        }

        $deptId = $submission->assignment->allocation->subject->course->department_id;

        if (in_array($deptId, TimetablePolicy::hodDepartmentIds($actor), true)) {
            return true;
        }

        if ($actor->can('assignments.submit') && $submission->student->user_id === $actor->getKey()) {
            return true;
        }

        return $actor->can('assignments.view')
            && $submission->student->guardians()->where('guardians.user_id', $actor->getKey())->exists();
    }
}
