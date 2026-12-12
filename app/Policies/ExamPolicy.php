<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\Exam;
use App\Models\Semester;
use App\Models\User;

/**
 * Exams (roadmap 5.4 / 5.5): Admin manages all exams; HOD manages only
 * exams whose semester belongs to their department's course; students/parents
 * view non-draft exams of their enrolled year + semester.
 */
final class ExamPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canAny(['exams.manage', 'exams.view']);
    }

    public function view(User $actor, Exam $exam): bool
    {
        return $this->viewAny($actor)
            && Exam::query()->visibleTo($actor)->whereKey($exam->getKey())->exists();
    }

    public function create(User $actor): bool
    {
        return $actor->can('exams.manage');
    }

    public function createForSemester(User $actor, Semester $semester): bool
    {
        if (! $actor->can('exams.manage')) {
            return false;
        }

        if ($this->isAdmin($actor)) {
            return true;
        }

        return in_array((int) $semester->course()->value('department_id'), TimetablePolicy::hodDepartmentIds($actor), true);
    }

    public function update(User $actor, Exam $exam): bool
    {
        return $actor->can('exams.manage') && $this->inDepartmentScope($actor, $exam);
    }

    public function delete(User $actor, Exam $exam): bool
    {
        return $this->update($actor, $exam);
    }

    public function manage(User $actor, Exam $exam): bool
    {
        return $this->update($actor, $exam);
    }

    public function publish(User $actor, Exam $exam): bool
    {
        return $actor->can('results.publish') && $this->isAdmin($actor);
    }

    private function inDepartmentScope(User $actor, Exam $exam): bool
    {
        if ($this->isAdmin($actor)) {
            return true;
        }

        $departmentId = (int) $exam->semester()->firstOrFail()->course()->value('department_id');

        return in_array($departmentId, TimetablePolicy::hodDepartmentIds($actor), true);
    }

    private function isAdmin(User $actor): bool
    {
        return $actor->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value]);
    }
}
