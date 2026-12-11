<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Roles;

use App\Livewire\Base\BaseForm;
use App\Models\User;
use App\Services\Accounts\RoleService;
use App\Support\Authorization\PermissionMatrix;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use LogicException;
use Spatie\Permission\Models\Role;

final class RoleForm extends BaseForm
{
    public string $name = '';

    /** @var list<string> */
    public array $permissions = [];

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[a-z0-9][a-z0-9 \-]*$/i', Rule::unique('roles', 'name')->ignore($this->roleId())],
            'permissions' => ['array'],
            'permissions.*' => ['string', Rule::in(PermissionMatrix::all())],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['name.regex' => 'Use letters, numbers, spaces and dashes only.'];
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    protected function handle(array $validated): Role
    {
        /** @var User $actor */
        $actor = auth()->user();
        $service = app(RoleService::class);
        /** @var list<string> $permissions */
        $permissions = array_values((array) ($validated['permissions'] ?? []));
        $id = $this->roleId();

        if ($id === null) {
            Gate::authorize('create', Role::class);

            return $service->create((string) $validated['name'], $permissions, $actor);
        }

        $role = Role::query()->findOrFail($id);
        Gate::authorize('update', $role);

        return $service->update($role, (string) $validated['name'], $permissions, $actor);
    }

    private function roleId(): ?int
    {
        $component = $this->getComponent();

        if (! $component instanceof RoleEdit) {
            throw new LogicException('RoleForm must be used by RoleEdit.');
        }

        return $component->roleId;
    }
}
