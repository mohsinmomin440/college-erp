<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\User;
use Spatie\Permission\Models\Role;

final class RolePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('roles.manage');
    }

    public function create(User $actor): bool
    {
        return $actor->can('roles.manage');
    }

    public function update(User $actor, Role $role): bool
    {
        return $actor->can('roles.manage') && $role->name !== RoleName::SuperAdmin->value;
    }

    public function delete(User $actor, Role $role): bool
    {
        return $actor->can('roles.manage') && ! RoleName::isSystem($role->name);
    }
}
