<?php

declare(strict_types=1);

namespace App\Services\Accounts;

use App\Enums\RoleName;
use App\Enums\StaffType;
use App\Models\User;

/**
 * Who may create/manage which staff (roadmap 5.1 + 5.4): Super Admin creates
 * Admins; Admin creates Faculty/Accountants; HOD creates Faculty in their own
 * department only. Shared by UserPolicy, the staff form and the import.
 */
final class StaffScope
{
    /** @return list<StaffType> */
    public function allowedTypes(User $actor): array
    {
        if (! $actor->can('staff.manage')) {
            return [];
        }

        if ($actor->isSuperAdmin()) {
            return StaffType::cases();
        }

        if ($actor->hasRole(RoleName::Admin->value)) {
            return [StaffType::Faculty, StaffType::Accountant];
        }

        if ($actor->hasRole(RoleName::Hod->value) && $actor->headedDepartmentId() !== null) {
            return [StaffType::Faculty];
        }

        return [];
    }

    /**
     * null = any department; [] = none.
     *
     * @return list<int>|null
     */
    public function allowedDepartmentIds(User $actor): ?array
    {
        if ($this->isCollegeWide($actor)) {
            return null;
        }

        $own = $actor->hasRole(RoleName::Hod->value) ? $actor->headedDepartmentId() : null;

        return $own === null ? [] : [$own];
    }

    public function canUseDepartment(User $actor, ?int $departmentId): bool
    {
        $allowed = $this->allowedDepartmentIds($actor);

        return $allowed === null || ($departmentId !== null && in_array($departmentId, $allowed, true));
    }

    public function isCollegeWide(User $actor): bool
    {
        return $actor->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value]) && $actor->can('staff.manage');
    }

    /** Can $actor edit / deactivate / re-invite $target? */
    public function canManage(User $actor, User $target): bool
    {
        if ($actor->is($target) || ! $actor->can('staff.manage')) {
            return false;
        }

        if ($target->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])) {
            return $actor->isSuperAdmin();
        }

        if ($this->isCollegeWide($actor)) {
            return true;
        }

        // HOD: only faculty (not other HODs) of their own department.
        $department = $actor->hasRole(RoleName::Hod->value) ? $actor->headedDepartmentId() : null;
        $target->loadMissing('faculty');

        return $department !== null
            && $target->faculty !== null
            && $target->faculty->department_id === $department
            && ! $target->hasRole(RoleName::Hod->value);
    }
}
