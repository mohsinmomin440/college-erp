<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\AudienceType;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Models\AcademicYear;
use App\Models\Course;
use App\Models\Division;
use App\Models\Notice;
use App\Models\SubjectAllocation;
use App\Models\User;

/**
 * Notice authorization (Phase 6A §3.2):
 * - Admin / Super Admin: manage any audience, view/edit/delete any notice.
 * - HOD: manage Department (own), Course (own dept), Division (own dept or allocated).
 * - Faculty: manage Division (only allocated divisions in the current year).
 * - View: notices.view + Notice::visibleTo($actor) (including attachment download).
 */
final class NoticePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canAny(['notices.view', 'notices.manage']);
    }

    public function view(User $actor, Notice $notice): bool
    {
        return $this->viewAny($actor)
            && Notice::query()->visibleTo($actor)->whereKey($notice->getKey())->exists();
    }

    public function manage(User $actor): bool
    {
        return $actor->status === UserStatus::Active && $actor->can('notices.manage');
    }

    /**
     * Whether $actor may target ($type, $ids) when creating or updating a notice.
     *
     * @param  list<int|string>  $ids
     */
    public function targetAudience(User $actor, AudienceType $type, array $ids): bool
    {
        if (! $this->manage($actor)) {
            return false;
        }

        if ($actor->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])) {
            return true;
        }

        $hodDeptIds = TimetablePolicy::hodDepartmentIds($actor);
        $facultyDivIds = $this->allocatedDivisionIds($actor);

        if ($hodDeptIds !== []) {
            $intIds = array_values(array_filter(array_map('intval', $ids), fn (int $v): bool => $v > 0));

            if ($intIds === []) {
                return false;
            }

            return match ($type) {
                AudienceType::Department => array_diff($intIds, $hodDeptIds) === [],
                AudienceType::Course => Course::query()
                    ->whereIn('id', $intIds)
                    ->whereNotIn('department_id', $hodDeptIds)
                    ->doesntExist(),
                AudienceType::Division => Division::query()
                    ->whereIn('id', $intIds)
                    ->whereHas('course', fn ($c) => $c->whereNotIn('department_id', $hodDeptIds))
                    ->whereNotIn('id', $facultyDivIds === [] ? [0] : $facultyDivIds)
                    ->doesntExist(),
                AudienceType::All, AudienceType::Role => false,
            };
        }

        if ($actor->hasRole(RoleName::Faculty->value)) {
            if ($type !== AudienceType::Division) {
                return false;
            }

            $intIds = array_values(array_filter(array_map('intval', $ids), fn (int $v): bool => $v > 0));

            return $intIds !== [] && array_diff($intIds, $facultyDivIds) === [];
        }

        return false;
    }

    public function update(User $actor, Notice $notice): bool
    {
        if (! $this->manage($actor)) {
            return false;
        }

        return $actor->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])
            || $notice->created_by === $actor->getKey();
    }

    public function delete(User $actor, Notice $notice): bool
    {
        return $this->update($actor, $notice);
    }

    /** @return list<int> */
    private function allocatedDivisionIds(User $actor): array
    {
        $yearId = AcademicYear::current()?->id;

        if ($yearId === null) {
            return [];
        }

        $facultyId = $actor->faculty()->value('id');

        if ($facultyId === null) {
            return [];
        }

        return SubjectAllocation::query()
            ->where('academic_year_id', $yearId)
            ->where('faculty_id', $facultyId)
            ->pluck('division_id')
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }
}
