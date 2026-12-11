<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\StaffType;
use App\Models\User;
use App\Services\Accounts\StaffScope;

/**
 * Staff accounts. List queries use User::visibleTo(); single records are
 * re-checked here (roadmap 5.5).
 */
final class UserPolicy
{
    public function __construct(private readonly StaffScope $scope) {}

    public function viewAny(User $actor): bool
    {
        return $actor->can('staff.manage');
    }

    public function view(User $actor, User $target): bool
    {
        if ($actor->is($target)) {
            return true;
        }

        return $actor->can('staff.manage')
            && User::query()->visibleTo($actor)->whereKey($target->getKey())->exists();
    }

    public function create(User $actor): bool
    {
        return $this->scope->allowedTypes($actor) !== [];
    }

    public function createType(User $actor, StaffType $type, ?int $departmentId = null): bool
    {
        if (! in_array($type, $this->scope->allowedTypes($actor), true)) {
            return false;
        }

        return ! $type->usesFacultyProfile() || $this->scope->canUseDepartment($actor, $departmentId);
    }

    public function update(User $actor, User $target): bool
    {
        return $this->scope->canManage($actor, $target);
    }

    public function deactivate(User $actor, User $target): bool
    {
        return $this->scope->canManage($actor, $target);
    }

    public function reactivate(User $actor, User $target): bool
    {
        return $this->scope->canManage($actor, $target);
    }

    public function resendInvite(User $actor, User $target): bool
    {
        return $this->scope->canManage($actor, $target);
    }

    public function sendPasswordReset(User $actor, User $target): bool
    {
        return $this->scope->canManage($actor, $target);
    }

    /** Department move is college-wide staff only (Admin/Super Admin). */
    public function moveDepartment(User $actor, User $target): bool
    {
        return $this->scope->isCollegeWide($actor) && $this->scope->canManage($actor, $target);
    }

    public function assignHod(User $actor, User $target): bool
    {
        return $this->scope->isCollegeWide($actor) && $this->scope->canManage($actor, $target);
    }

    public function manageRoles(User $actor, User $target): bool
    {
        return $actor->can('roles.manage');
    }
}
