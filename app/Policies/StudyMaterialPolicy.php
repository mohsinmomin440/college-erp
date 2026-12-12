<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\AcademicYear;
use App\Models\StudyMaterial;
use App\Models\SubjectAllocation;
use App\Models\User;

/**
 * Study material authorization (Phase 6B §4.2):
 * - Parents cannot list or download.
 * - Students enrolled in the subject's semester & academic year can list and download.
 * - Faculty with a subject allocation in the current year can upload.
 * - Uploader, HOD (department), or Admin/Super Admin can delete.
 */
final class StudyMaterialPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value, RoleName::Hod->value])
            || $actor->canAny(['assignments.manage', 'assignments.submit']);
    }

    public function view(User $actor, StudyMaterial $material): bool
    {
        return $this->viewAny($actor)
            && StudyMaterial::query()->visibleTo($actor)->whereKey($material->getKey())->exists();
    }

    public function upload(User $actor): bool
    {
        return $actor->can('assignments.manage');
    }

    public function uploadForSubject(User $actor, int $subjectId, ?int $academicYearId = null): bool
    {
        if (! $this->upload($actor)) {
            return false;
        }

        $yearId = $academicYearId ?? AcademicYear::current()?->id;
        $facultyId = $actor->faculty()->value('id');

        if ($yearId === null || $facultyId === null) {
            return false;
        }

        return SubjectAllocation::query()
            ->where('academic_year_id', $yearId)
            ->where('subject_id', $subjectId)
            ->where('faculty_id', $facultyId)
            ->exists();
    }

    public function delete(User $actor, StudyMaterial $material): bool
    {
        if ($actor->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])) {
            return true;
        }

        if ($actor->can('assignments.manage') && $material->uploaded_by === $actor->getKey()) {
            return true;
        }

        $material->loadMissing('subject.course:id,department_id');

        return in_array($material->subject->course->department_id, TimetablePolicy::hodDepartmentIds($actor), true);
    }
}
