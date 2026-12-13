<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\Student;
use App\Models\User;

/**
 * Students: lists use Student::visibleTo(); single records are re-checked here
 * (roadmap 5.5). Writes need students.manage (Admin / Super Admin).
 */
final class StudentPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canAny(['students.view', 'students.manage']);
    }

    public function view(User $actor, Student $student): bool
    {
        return $this->viewAny($actor)
            && Student::query()->visibleTo($actor)->whereKey($student->getKey())->exists();
    }

    public function create(User $actor): bool
    {
        return $actor->can('students.manage');
    }

    public function update(User $actor, Student $student): bool
    {
        return $actor->can('students.manage');
    }

    /** Bulk actions: import and promotion. */
    public function manage(User $actor): bool
    {
        return $actor->can('students.manage');
    }

    /** Personal data export (privacy request): Admin or Super Admin only. */
    public function exportData(User $actor, Student $student): bool
    {
        return $actor->can('students.manage')
            && $actor->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value]);
    }
}
