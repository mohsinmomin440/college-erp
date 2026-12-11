<?php

declare(strict_types=1);

namespace App\Livewire\Academic;

use App\Livewire\Academic\Forms\CourseForm;
use App\Livewire\Academic\Forms\MasterDataForm;
use App\Livewire\Base\Table\Column;
use App\Livewire\Base\Table\Filter;
use App\Models\Course;
use App\Models\Department;
use Illuminate\Database\Eloquent\Builder;

/**
 * @extends MasterDataTable<Course>
 */
final class CourseIndex extends MasterDataTable
{
    public CourseForm $form;

    protected function modelClass(): string
    {
        return Course::class;
    }

    protected function form(): MasterDataForm
    {
        return $this->form;
    }

    protected function query(): Builder
    {
        return Course::query()->with('department:id,code')->withCount(['semesters', 'subjects']);
    }

    protected function columns(): array
    {
        return [
            Column::make('code', 'Code')->sortable()->searchable(),
            Column::make('name', 'Name')->sortable()->searchable(),
            Column::make('department.code', 'Dept'),
            Column::make('duration_years', 'Years')->alignRight(),
            Column::make('semesters_count', 'Semesters')->alignRight(),
            Column::make('subjects_count', 'Subjects')->alignRight(),
            $this->statusColumn(),
            $this->actionsColumn(),
        ];
    }

    protected function filters(): array
    {
        return [
            Filter::make('department_id', 'Department', Department::options()),
            Filter::make('is_active', 'Status', ['1' => 'Active', '0' => 'Inactive']),
        ];
    }

    protected function formData(): array
    {
        return ['departments' => Department::options(activeOnly: $this->editingId === null)];
    }

    protected function defaultSort(): string
    {
        return 'code';
    }

    protected function noun(): string
    {
        return 'course';
    }

    protected function description(): string
    {
        return 'Programmes offered by a department. A course with subjects or divisions cannot be deleted.';
    }

    protected function formView(): string
    {
        return 'livewire.academic.forms.course';
    }

    protected function title(): string
    {
        return 'Courses';
    }
}
