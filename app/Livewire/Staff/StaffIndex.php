<?php

declare(strict_types=1);

namespace App\Livewire\Staff;

use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Livewire\Base\BaseDataTable;
use App\Livewire\Base\Table\Column;
use App\Livewire\Base\Table\Filter;
use App\Livewire\Concerns\ManagesStaffAccounts;
use App\Models\Department;
use App\Models\User;
use App\Services\Accounts\StaffScope;
use App\Support\DataMask;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Staff list: Admin sees everybody, HOD their department (User::visibleTo).
 *
 * @extends BaseDataTable<User>
 */
final class StaffIndex extends BaseDataTable
{
    use ManagesStaffAccounts;

    public function mount(): void
    {
        $this->authorize('viewAny', User::class);
        parent::mount();
    }

    protected function query(): Builder
    {
        return User::query()
            ->staff()
            ->visibleTo($this->actor())
            ->with(['faculty.department', 'staffProfile', 'roles']);
    }

    protected function columns(): array
    {
        $full = DataMask::canSeeFullPersonalData($this->actor());

        return [
            Column::make('login_id', 'Employee code')->sortable()->searchable(),
            Column::make('name', 'Name')->sortable()->searchable(),
            Column::make('email', 'Email')->searchable($full)->format(fn (Model $u): string => $u instanceof User
                ? ($full ? ($u->email ?? '—') : DataMask::email($u->email))
                : '—'),
            Column::make('roles', 'Roles')->html()->format(fn (Model $u): string => $this->roleBadges($u)),
            Column::make('department', 'Department')->format(fn (Model $u): string => $u->getRelationValue('faculty')?->department->code ?? '—'),
            Column::make('status', 'Status')->html()->format(fn (Model $u): string => $this->statusBadge($u)),
            Column::make('actions', '')->html()->alignRight()->format(fn (Model $u): string => view('livewire.staff._row-actions', ['row' => $u])->render()),
        ];
    }

    protected function filters(): array
    {
        $filters = [
            Filter::make('status', 'Status', UserStatus::options()),
            Filter::make('type', 'Type', ['faculty' => 'Faculty', 'office' => 'Office staff'])
                ->using(fn (Builder $q, string $v): Builder => $v === 'faculty' ? $q->whereHas('faculty') : $q->whereHas('staffProfile')),
        ];

        if (app(StaffScope::class)->isCollegeWide($this->actor())) {
            $filters[] = Filter::make('department', 'Department', Department::options())
                ->using(fn (Builder $q, string $v): Builder => $q->whereHas('faculty', fn (Builder $f) => $f->where('department_id', (int) $v)));
        }

        return $filters;
    }

    protected function defaultSort(): string
    {
        return 'name';
    }

    protected function emptyMessage(): string
    {
        return 'No staff found.';
    }

    protected function view(): string
    {
        return 'livewire.staff.index';
    }

    protected function title(): string
    {
        return 'Staff';
    }

    private function roleBadges(Model $user): string
    {
        return $user->getRelationValue('roles')
            ->map(function (Model $role): string {
                $enum = RoleName::tryFrom((string) $role->getAttribute('name'));

                return view('partials.badge', [
                    'color' => $enum?->color() ?? 'slate',
                    'text' => $enum?->label() ?? (string) $role->getAttribute('name'),
                ])->render();
            })
            ->implode(' ');
    }

    private function statusBadge(Model $user): string
    {
        /** @var UserStatus $status */
        $status = $user->getAttribute('status');

        return view('partials.badge', ['color' => $status->color(), 'text' => $status->label()])->render();
    }
}
