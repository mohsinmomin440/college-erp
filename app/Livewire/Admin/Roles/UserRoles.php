<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Roles;

use App\Enums\RoleName;
use App\Exceptions\Domain\DomainException;
use App\Models\User;
use App\Services\Accounts\RoleService;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Spatie\Permission\Models\Role;

/** Assign/revoke a user's roles and show their effective permissions (Module 2). */
final class UserRoles extends Component
{
    #[Locked]
    public int $userId;

    /** @var list<string> */
    public array $roles = [];

    public function mount(User $user): void
    {
        $this->authorize('manageRoles', $user);
        $this->userId = $user->id;
        $this->roles = $user->roles()->pluck('name')->values()->all();
    }

    public function save(RoleService $service): void
    {
        $user = User::query()->with(['roles', 'faculty'])->findOrFail($this->userId);
        $this->authorize('manageRoles', $user);

        $this->validate([
            'roles' => ['array'],
            'roles.*' => ['string', Rule::exists('roles', 'name')],
        ]);

        /** @var User $actor */
        $actor = auth()->user();

        try {
            $service->syncUserRoles($user, $this->roles, $actor);
            Toast::success('Roles updated.', $this);
        } catch (DomainException $e) {
            $this->roles = $user->roles()->pluck('name')->values()->all();
            Toast::error($e->getMessage(), $this);
        }
    }

    public function render(): View
    {
        $user = User::query()->with(['roles', 'faculty'])->findOrFail($this->userId);

        return view('livewire.admin.roles.user-roles', [
            'user' => $user,
            'allRoles' => Role::query()->orderBy('id')->get(),
            'effective' => $user->getAllPermissions()->pluck('name')->sort()->values()->all(),
            'labels' => fn (string $name): string => RoleName::tryFrom($name)?->label() ?? $name,
            'provisioned' => fn (string $name): bool => RoleName::tryFrom($name)?->isProvisionedOnly() === true,
        ])->title('Roles: '.$user->name);
    }
}
