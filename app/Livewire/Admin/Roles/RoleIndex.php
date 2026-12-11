<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Roles;

use App\Enums\RoleName;
use App\Exceptions\Domain\DomainException;
use App\Livewire\Base\BaseDataTable;
use App\Livewire\Base\Table\Column;
use App\Models\User;
use App\Services\Accounts\RoleService;
use App\Support\Toast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\Models\Role;

/**
 * @extends BaseDataTable<Role>
 */
final class RoleIndex extends BaseDataTable
{
    public function mount(): void
    {
        $this->authorize('viewAny', Role::class);
        parent::mount();
    }

    public function delete(int $id, RoleService $roles): void
    {
        $role = Role::query()->findOrFail($id);
        $this->authorize('delete', $role);

        /** @var User $actor */
        $actor = auth()->user();

        try {
            $roles->delete($role, $actor);
            Toast::success('Role deleted.', $this);
        } catch (DomainException $e) {
            Toast::error($e->getMessage(), $this);
        }
    }

    protected function query(): Builder
    {
        return Role::query()->withCount(['users', 'permissions']);
    }

    protected function columns(): array
    {
        return [
            Column::make('name', 'Role')->sortable()->searchable()
                ->format(fn (Model $r): string => RoleName::tryFrom((string) $r->getAttribute('name'))?->label() ?? (string) $r->getAttribute('name')),
            Column::make('type', 'Type')->html()->format(fn (Model $r): string => view('partials.badge', RoleName::isSystem((string) $r->getAttribute('name'))
                ? ['color' => 'indigo', 'text' => 'System']
                : ['color' => 'slate', 'text' => 'Custom'])->render()),
            Column::make('users_count', 'Users')->alignRight(),
            Column::make('permissions_count', 'Permissions')->alignRight(),
            Column::make('actions', '')->html()->alignRight()->format(fn (Model $r): string => view('livewire.admin.roles._row-actions', ['row' => $r])->render()),
        ];
    }

    protected function defaultSort(): string
    {
        return 'id';
    }

    protected function view(): string
    {
        return 'livewire.admin.roles.index';
    }

    protected function title(): string
    {
        return 'Roles & Permissions';
    }
}
