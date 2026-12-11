<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Contracts\Session\Session;
use Illuminate\Database\Eloquent\Collection;
use Spatie\Permission\Models\Role;

/**
 * The role a multi-role user is currently "acting as" (roadmap 5.1). Stored in
 * the session; drives the sidebar and the dashboard. Authorization itself still
 * uses all of the user's permissions (Policies).
 */
final class ActiveRole
{
    public const SESSION_KEY = 'active_role';

    /** @var array<int, Role|null> per-request cache keyed by user id */
    private array $resolved = [];

    public function __construct(private readonly ?Session $session) {}

    /** Current role (falls back to the highest-priority role the user still has). */
    public function for(User $user): ?Role
    {
        if (array_key_exists($user->id, $this->resolved)) {
            return $this->resolved[$user->id];
        }

        $roles = $this->rolesOf($user);
        $wanted = $this->session?->get(self::SESSION_KEY);

        $role = $roles->firstWhere('name', $wanted) ?? $this->defaultRole($roles);

        return $this->resolved[$user->id] = $role;
    }

    public function name(User $user): ?string
    {
        return $this->for($user)?->name;
    }

    /** Switch to $role if the user holds it. Returns false otherwise. */
    public function switch(User $user, string $role): bool
    {
        if (! $this->rolesOf($user)->contains('name', $role)) {
            return false;
        }

        $this->session?->put(self::SESSION_KEY, $role);
        unset($this->resolved[$user->id]);

        return true;
    }

    public function dashboardRoute(User $user): string
    {
        $enum = RoleName::tryFrom((string) $this->name($user));

        return $enum?->dashboardRoute() ?? 'dashboard';
    }

    /** Does the active role grant $permission? Users without roles fall back to Gate checks. */
    public function allows(User $user, string $permission): bool
    {
        $role = $this->for($user);

        if ($role === null) {
            return $user->can($permission);
        }

        return $role->permissions->contains('name', $permission);
    }

    /** @return Collection<int, Role> */
    public function rolesOf(User $user): Collection
    {
        /** @var Collection<int, Role> $roles */
        $roles = Role::query()
            ->with('permissions')
            ->whereIn('id', $user->roles()->pluck('roles.id'))
            ->get();

        return $roles;
    }

    /**
     * @param  Collection<int, Role>  $roles
     */
    private function defaultRole(Collection $roles): ?Role
    {
        $priority = array_flip(RoleName::values());

        return $roles->sortBy(fn (Role $r): int => $priority[$r->name] ?? 100)->first();
    }
}
