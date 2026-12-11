<?php

declare(strict_types=1);

namespace App\Livewire\Academic;

use App\Livewire\Academic\Forms\DepartmentForm;
use App\Livewire\Academic\Forms\MasterDataForm;
use App\Livewire\Base\Table\Column;
use App\Livewire\Base\Table\Filter;
use App\Models\Department;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends MasterDataTable<Department>
 */
final class DepartmentIndex extends MasterDataTable
{
    public DepartmentForm $form;

    protected function modelClass(): string
    {
        return Department::class;
    }

    protected function form(): MasterDataForm
    {
        return $this->form;
    }

    protected function query(): Builder
    {
        return Department::query()->with('hod.user:id,name')->withCount(['courses', 'faculties']);
    }

    protected function columns(): array
    {
        return [
            Column::make('code', 'Code')->sortable()->searchable(),
            Column::make('name', 'Name')->sortable()->searchable(),
            Column::make('hod', 'HOD')->format(fn (Model $d): string => $d->getRelationValue('hod')?->user->name ?? '—'),
            Column::make('courses_count', 'Courses')->alignRight(),
            Column::make('faculties_count', 'Faculty')->alignRight(),
            $this->statusColumn(),
            $this->actionsColumn(),
        ];
    }

    protected function filters(): array
    {
        return [Filter::make('is_active', 'Status', ['1' => 'Active', '0' => 'Inactive'])];
    }

    protected function defaultSort(): string
    {
        return 'name';
    }

    protected function noun(): string
    {
        return 'department';
    }

    protected function description(): string
    {
        return 'A department with courses or faculty cannot be deleted; deactivate it instead.';
    }

    protected function formView(): string
    {
        return 'livewire.academic.forms.department';
    }

    protected function title(): string
    {
        return 'Departments';
    }
}
