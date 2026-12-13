<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\Division;
use App\Models\SubjectAllocation;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use WeakMap;

/**
 * Academic Setup (roadmap 5.4): Admin/Super Admin manage (academic.manage);
 * HOD and Faculty view (academic.view). Subject allocations are additionally
 * scoped with visibleTo (roadmap 5.5). Registered for every academic model.
 */
final class AcademicPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canAny(['academic.view', 'academic.manage']);
    }

    public function view(User $actor, Model $record): bool
    {
        if (! $this->viewAny($actor)) {
            return false;
        }

        return ! $record instanceof SubjectAllocation
            || SubjectAllocation::query()->visibleTo($actor)->whereKey($record->getKey())->exists();
    }

    /** Class-level actions: create, "set current", clone year. */
    public function manage(User $actor): bool
    {
        return $actor->can('academic.manage');
    }

    public function create(User $actor): bool
    {
        return $this->manage($actor);
    }

    public function update(User $actor, Model $record): bool
    {
        return $this->manage($actor);
    }

    public function delete(User $actor, Model $record): bool
    {
        return $this->manage($actor);
    }

    public function assignBatches(User $actor, Division $division): bool
    {
        if ($this->manage($actor)) {
            return true;
        }

        if (! $actor->can('academic.view') || ! $actor->hasRole(RoleName::Hod->value)) {
            return false;
        }

        $departmentId = $division->relationLoaded('course')
            ? $division->course->department_id
            : $division->course()->value('department_id');

        return in_array((int) $departmentId, self::hodDepartmentIdsFor($actor), true);
    }

    /**
     * HOD department ids, worked out once per User instance so a list page
     * that checks every row does not query per row.
     *
     * @return list<int>
     */
    private static function hodDepartmentIdsFor(User $actor): array
    {
        /** @var WeakMap<User, list<int>> $cache */
        static $cache = new WeakMap;

        return $cache[$actor] ??= TimetablePolicy::hodDepartmentIds($actor);
    }
}
