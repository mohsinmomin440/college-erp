<?php

declare(strict_types=1);

namespace App\Livewire\Academic;

use App\Livewire\Academic\Forms\DivisionForm;
use App\Livewire\Academic\Forms\MasterDataForm;
use App\Livewire\Base\Table\Column;
use App\Livewire\Base\Table\Filter;
use App\Models\AcademicYear;
use App\Models\Course;
use App\Models\Division;
use App\Models\Semester;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends MasterDataTable<Division>
 */
final class DivisionIndex extends MasterDataTable
{
    public DivisionForm $form;

    public function mount(): void
    {
        parent::mount();

        if (! isset($this->filters['academic_year_id']) && ($year = $this->contextYearId()) !== null) {
            $this->filters['academic_year_id'] = (string) $year;
        }
    }

    public function updatedFormCourseId(): void
    {
        $this->form->semester_id = '';
    }

    protected function modelClass(): string
    {
        return Division::class;
    }

    protected function form(): MasterDataForm
    {
        return $this->form;
    }

    protected function query(): Builder
    {
        return Division::query()
            ->with(['course:id,code,department_id', 'semester:id,number', 'academicYear:id,name'])
            ->withCount(['batches', 'allocations'])
            ->orderBy('course_id')->orderBy('semester_id');
    }

    protected function columns(): array
    {
        return [
            Column::make('division', 'Division')->format(fn (Model $d): string => $d instanceof Division ? $d->label() : ''),
            Column::make('name', 'Name')->sortable()->searchable(),
            Column::make('academicYear.name', 'Year'),
            Column::make('capacity', 'Seats')->sortable()->alignRight(),
            Column::make('batches_count', 'Batches')->alignRight(),
            Column::make('allocations_count', 'Allocations')->alignRight(),
            $this->statusColumn(),
            $this->actionsColumn(),
        ];
    }

    protected function filters(): array
    {
        return [
            Filter::make('academic_year_id', 'Year', AcademicYear::options()),
            Filter::make('course_id', 'Course', Course::options()),
        ];
    }

    protected function formData(): array
    {
        $creating = $this->editingId === null;

        return [
            'years' => AcademicYear::options(activeOnly: $creating),
            'courses' => Course::options(activeOnly: $creating),
            'semesters' => $this->form->course_id === '' ? [] : Semester::options((int) $this->form->course_id),
        ];
    }

    protected function extraRowActionsView(): string
    {
        return 'livewire.academic._division-actions';
    }

    protected function defaultSort(): string
    {
        return 'name';
    }

    protected function noun(): string
    {
        return 'division';
    }

    protected function description(): string
    {
        return 'Classes of a semester in one academic year. Practical batches are managed per division.';
    }

    protected function formView(): string
    {
        return 'livewire.academic.forms.division';
    }

    protected function title(): string
    {
        return 'Divisions';
    }
}
