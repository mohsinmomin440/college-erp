<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Roles;

use App\Enums\RoleName;
use App\Exceptions\Domain\DomainException;
use App\Support\Authorization\PermissionMatrix;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Spatie\Permission\Models\Role;

/** Create a custom role or edit a role's permission bundle (grouped checkboxes). */
final class RoleEdit extends Component
{
    #[Locked]
    public ?int $roleId = null;

    public RoleForm $form;

    public function mount(?Role $role = null): void
    {
        if ($role !== null && $role->exists) {
            $this->authorize('viewAny', Role::class);
            $this->roleId = $role->id;
            $this->form->name = $role->name;
            $this->form->permissions = $role->permissions()->pluck('name')->values()->all();

            return;
        }

        $this->authorize('create', Role::class);
    }

    public function save(): void
    {
        try {
            $role = $this->form->submit();
        } catch (DomainException $e) {
            Toast::error($e->getMessage(), $this);

            return;
        }

        if ($this->roleId === null && $role instanceof Role) {
            Toast::success('Role created.');
            $this->redirectRoute('admin.roles.edit', ['role' => $role->id], navigate: true);
        }
    }

    public function render(): View
    {
        $role = $this->roleId !== null ? Role::query()->findOrFail($this->roleId) : null;
        $isSystem = $role !== null && RoleName::isSystem($role->name);

        return view('livewire.admin.roles.edit', [
            'role' => $role,
            'isSystem' => $isSystem,
            'locked' => $role !== null && auth()->user()?->cannot('update', $role) === true,
            'groups' => PermissionMatrix::groups(),
        ])->title($role === null ? 'New role' : 'Role: '.(RoleName::tryFrom($role->name)?->label() ?? $role->name));
    }
}
