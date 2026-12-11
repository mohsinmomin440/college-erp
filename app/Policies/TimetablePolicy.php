<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\Department;
use App\Models\Division;
use App\Models\TimetableEntry;
use App\Models\User;

/**
 * Timetable (roadmap 5.2): Admin / Super Admin build every division's
 * timetable, HOD only divisions of their department; everyone with
 * timetable.view sees the timetables relevant to them.
 */
final class TimetablePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canAny(['timetable.view', 'timetable.manage']);
    }

    /** Open the builder at all. */
    public function build(User $actor): bool
    {
        return $actor->can('timetable.manage');
    }

    public function manageDivision(User $actor, Division $division): bool
    {
        if (! $actor->can('timetable.manage')) {
            return false;
        }

        if ($actor->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])) {
            return true;
        }

        return in_array($division->course()->value('department_id'), self::hodDepartmentIds($actor), true);
    }

    public function update(User $actor, TimetableEntry $entry): bool
    {
        return $this->manageDivision($actor, $entry->division);
    }

    /** @return list<int> */
    public static function hodDepartmentIds(User $actor): array
    {
        if (! $actor->hasRole(RoleName::Hod->value)) {
            return [];
        }

        $facultyId = $actor->faculty()->value('id');

        return $facultyId === null ? [] : Department::query()->where('hod_faculty_id', $facultyId)->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }
}
