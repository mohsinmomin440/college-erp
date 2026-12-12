<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\MarkSheet;
use App\Models\SubjectAllocation;
use App\Models\User;

/**
 * Mark sheets (Phase 5B §4.1):
 * - enter: faculty with marks.enter + subject allocation for (exam year, subject, division)
 * - verify: HOD of the subject's department with marks.verify
 * - view: Admin (exams.manage), HOD of dept, or allocated faculty
 */
final class MarkSheetPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canAny(['marks.enter', 'marks.verify', 'exams.manage']);
    }

    public function view(User $actor, MarkSheet $sheet): bool
    {
        if ($actor->can('exams.manage')) {
            if ($actor->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])) {
                return true;
            }

            if ($this->inHodDepartment($actor, $sheet)) {
                return true;
            }
        }

        if ($this->verify($actor, $sheet)) {
            return true;
        }

        return $this->enter($actor, $sheet);
    }

    public function enter(User $actor, MarkSheet $sheet): bool
    {
        if (! $actor->can('marks.enter')) {
            return false;
        }

        $facultyId = $actor->faculty()->value('id');

        if ($facultyId === null) {
            return false;
        }

        // A division belongs to one academic year, so (subject, division) pins the
        // allocation. A supplementary sheet can use an earlier year's division,
        // so the exam's own year is deliberately not compared.
        return SubjectAllocation::query()
            ->where('subject_id', $sheet->subject_id)
            ->where('division_id', $sheet->division_id)
            ->where('faculty_id', $facultyId)
            ->exists();
    }

    public function verify(User $actor, MarkSheet $sheet): bool
    {
        return $actor->can('marks.verify') && $this->inHodDepartment($actor, $sheet);
    }

    private function inHodDepartment(User $actor, MarkSheet $sheet): bool
    {
        $departmentId = (int) $sheet->subject()->firstOrFail()->course()->value('department_id');

        return in_array($departmentId, TimetablePolicy::hodDepartmentIds($actor), true);
    }
}
