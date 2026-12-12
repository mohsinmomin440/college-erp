<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\RoleName;
use App\Enums\StudentStatus;
use App\Models\Assignment;
use App\Models\Student;
use App\Models\SubjectAllocation;
use App\Models\User;
use App\Services\Assignments\AssignmentService;

/**
 * Assignment authorization (Phase 6B §4.2):
 * - Admin / HOD: read-only view of visible assignments.
 * - Faculty: create/edit/delete/grade assignments of their own SubjectAllocations.
 * - Student: view & submit own roster assignments.
 * - Parent: read-only view of linked children's assignments.
 */
final class AssignmentPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canAny(['assignments.manage', 'assignments.submit', 'assignments.view'])
            || $actor->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value, RoleName::Hod->value]);
    }

    public function view(User $actor, Assignment $assignment): bool
    {
        return $this->viewAny($actor)
            && Assignment::query()->visibleTo($actor)->whereKey($assignment->getKey())->exists();
    }

    public function create(User $actor): bool
    {
        return $actor->can('assignments.manage');
    }

    public function createForAllocation(User $actor, SubjectAllocation $allocation): bool
    {
        if (! $this->create($actor)) {
            return false;
        }

        $allocation->loadMissing('faculty:id,user_id');

        return $allocation->faculty->user_id === $actor->getKey();
    }

    public function update(User $actor, Assignment $assignment): bool
    {
        if (! $this->create($actor)) {
            return false;
        }

        $assignment->loadMissing('allocation.faculty:id,user_id');

        return $assignment->allocation->faculty->user_id === $actor->getKey();
    }

    public function delete(User $actor, Assignment $assignment): bool
    {
        return $this->update($actor, $assignment);
    }

    public function grade(User $actor, Assignment $assignment): bool
    {
        return $this->update($actor, $assignment);
    }

    public function submit(User $actor, Assignment $assignment): bool
    {
        if (! $actor->can('assignments.submit')) {
            return false;
        }

        $student = Student::query()
            ->where('user_id', $actor->getKey())
            ->whereNotIn('status', [StudentStatus::Dropped->value, StudentStatus::TcIssued->value])
            ->first();

        if ($student === null) {
            return false;
        }

        return app(AssignmentService::class)->isOnRoster($assignment, $student);
    }
}
