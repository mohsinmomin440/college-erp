<?php

declare(strict_types=1);

namespace App\Services\Accounts;

use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Exceptions\Domain\LastSuperAdminException;
use App\Exceptions\Domain\RoleInUseException;
use App\Exceptions\Domain\StaffActionNotAllowedException;
use App\Exceptions\Domain\SystemRoleException;
use App\Models\User;
use App\Support\Authorization\PermissionMatrix;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Role & permission management (Module 2). Every change is audit-logged and
 * flushes the permission cache. System roles cannot be renamed or deleted;
 * the super-admin bundle is locked; the last Super Admin keeps their role.
 */
final class RoleService
{
    public function __construct(private readonly PermissionRegistrar $registrar) {}

    /**
     * @param  list<string>  $permissions
     */
    public function create(string $name, array $permissions, User $actor): Role
    {
        $name = Str::slug($name);

        return DB::transaction(function () use ($name, $permissions, $actor): Role {
            $role = Role::query()->create(['name' => $name, 'guard_name' => 'web']);
            $role->syncPermissions($this->filter($permissions));
            $this->log($actor, $role, 'role_created', ['permissions' => $this->filter($permissions)]);
            $this->flush();

            return $role;
        });
    }

    /**
     * @param  list<string>  $permissions
     */
    public function update(Role $role, ?string $name, array $permissions, User $actor): Role
    {
        $isSystem = RoleName::isSystem($role->name);

        if ($isSystem && $name !== null && Str::slug($name) !== $role->name) {
            throw new SystemRoleException('System roles cannot be renamed.');
        }

        if ($role->name === RoleName::SuperAdmin->value) {
            throw new SystemRoleException('The Super Admin permission bundle is locked.');
        }

        return DB::transaction(function () use ($role, $name, $permissions, $actor, $isSystem): Role {
            $before = $role->permissions()->pluck('name')->sort()->values()->all();

            if (! $isSystem && $name !== null) {
                $role->name = Str::slug($name);
                $role->save();
            }

            $role->syncPermissions($this->filter($permissions));
            $this->log($actor, $role, 'role_updated', ['before' => $before, 'after' => $this->filter($permissions)]);
            $this->flush();

            return $role;
        });
    }

    public function delete(Role $role, User $actor): void
    {
        if (RoleName::isSystem($role->name)) {
            throw new SystemRoleException('System roles cannot be deleted.');
        }

        $users = $role->users()->count();

        if ($users > 0) {
            throw new RoleInUseException("This role is assigned to {$users} user(s). Remove it from them first.");
        }

        DB::transaction(function () use ($role, $actor): void {
            $this->log($actor, $role, 'role_deleted', ['name' => $role->name]);
            $role->delete();
        });

        $this->flush();
    }

    /**
     * Replace a user's roles.
     *
     * @param  list<string>  $roles
     */
    public function syncUserRoles(User $user, array $roles, User $actor): void
    {
        $roles = array_values(array_unique($roles));
        $user->loadMissing(['roles', 'faculty']);
        $current = $user->roles->pluck('name')->all();

        foreach (array_diff($roles, $current) as $added) {
            $enum = RoleName::tryFrom($added);

            if ($enum?->isProvisionedOnly() === true) {
                throw new StaffActionNotAllowedException("The {$enum->label()} role is assigned automatically by its own workflow.");
            }

            if ($enum?->needsFacultyProfile() === true && $user->faculty === null) {
                throw new StaffActionNotAllowedException("The {$enum->label()} role needs a faculty profile.");
            }
        }

        DB::transaction(function () use ($user, $roles, $current, $actor): void {
            $removingSuperAdmin = in_array(RoleName::SuperAdmin->value, $current, true)
                && ! in_array(RoleName::SuperAdmin->value, $roles, true);

            if ($removingSuperAdmin) {
                // Lock the super admins so two concurrent removals cannot both pass.
                $remaining = User::role(RoleName::SuperAdmin->value)
                    ->where('status', UserStatus::Active->value)
                    ->whereKeyNot($user->id)
                    ->lockForUpdate()
                    ->count();

                if ($remaining === 0) {
                    throw new LastSuperAdminException('The last Super Admin cannot lose the Super Admin role.');
                }
            }

            $user->syncRoles($roles);

            activity('audit')->causedBy($actor)->performedOn($user)->event('roles_changed')
                ->withProperties(['before' => array_values($current), 'after' => $roles])
                ->log('User roles changed');
        });

        $this->flush();
    }

    /**
     * @param  list<string>  $permissions
     * @return list<string>
     */
    private function filter(array $permissions): array
    {
        return array_values(array_intersect(PermissionMatrix::all(), $permissions));
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function log(User $actor, Role $role, string $event, array $properties): void
    {
        activity('audit')->causedBy($actor)->performedOn($role)->event($event)
            ->withProperties($properties)->log(Str::headline($event).': '.$role->name);
    }

    private function flush(): void
    {
        $this->registrar->forgetCachedPermissions();
    }
}
