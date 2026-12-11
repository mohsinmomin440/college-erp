<?php

declare(strict_types=1);

namespace App\Livewire\Academic;

use App\Livewire\Academic\Forms\MasterDataForm;
use App\Livewire\Academic\Forms\SemesterForm;
use App\Livewire\Base\Table\Column;
use App\Livewire\Base\Table\Filter;
use App\Models\Course;
use App\Models\Semester;
use Illuminate\Database\Eloquent\Builder;

/**
 * @extends MasterDataTable<Semester>
 */
final class SemesterIndex extends MasterDataTable
{
    public SemesterForm $form;

    protected function modelClass(): string
    {
        return Semester::class;
    }

    protected function form(): MasterDataForm
    {
        return $this->form;
    }

    protected function query(): Builder
    {
        return Semester::query()->with('course:id,code')->withCount(['subjects', 'divisions'])->orderBy('course_id');
    }

    protected function columns(): array
    {
        return [
            Column::make('course.code', 'Course')->searchable(),
            Column::make('number', 'No.')->sortable()->alignRight(),
            Column::make('name', 'Name')->sortable()->searchable(),
            Column::make('subjects_count', 'Subjects')->alignRight(),
            Column::make('divisions_count', 'Divisions')->alignRight(),
            $this->statusColumn(),
            $this->actionsColumn(),
        ];
    }

    protected function filters(): array
    {
        return [Filter::make('course_id', 'Course', Course::options())];
    }

    protected function formData(): array
    {
        return ['courses' => Course::options(activeOnly: $this->editingId === null)];
    }

    protected function defaultSort(): string
    {
        return 'number';
    }

    protected function noun(): string
    {
        return 'semester';
    }

    protected function description(): string
    {
        return 'Semesters are created with their course. A semester with subjects or divisions cannot be deleted.';
    }

    protected function formView(): string
    {
        return 'livewire.academic.forms.semester';
    }

    protected function title(): string
    {
        return 'Semesters';
    }
}
