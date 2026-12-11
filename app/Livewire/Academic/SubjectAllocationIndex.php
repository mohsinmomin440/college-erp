<?php

declare(strict_types=1);

namespace App\Livewire\Academic;

use App\Livewire\Academic\Forms\MasterDataForm;
use App\Livewire\Academic\Forms\SubjectAllocationForm;
use App\Livewire\Base\Table\Column;
use App\Livewire\Base\Table\Filter;
use App\Models\AcademicYear;
use App\Models\Batch;
use App\Models\Division;
use App\Models\Faculty;
use App\Models\Subject;
use App\Models\SubjectAllocation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Subject allocation screen: faculty ↔ subject + division (+ batch). Admin
 * manages; HOD sees their department's allocations, faculty their own (visibleTo).
 *
 * @extends MasterDataTable<SubjectAllocation>
 */
final class SubjectAllocationIndex extends MasterDataTable
{
    public SubjectAllocationForm $form;

    public function mount(): void
    {
        parent::mount();

        if (! isset($this->filters['academic_year_id']) && ($year = $this->contextYearId()) !== null) {
            $this->filters['academic_year_id'] = (string) $year;
        }
    }

    public function updatedFormDivisionId(): void
    {
        $this->form->subject_id = '';
        $this->form->batch_id = '';
    }

    public function updatedFiltersAcademicYearId(): void
    {
        unset($this->filters['division_id']);
    }

    protected function modelClass(): string
    {
        return SubjectAllocation::class;
    }

    protected function form(): MasterDataForm
    {
        return $this->form;
    }

    protected function query(): Builder
    {
        return SubjectAllocation::query()
            ->visibleTo($this->actor())
            ->with([
                'subject:id,code,name', 'batch:id,name', 'faculty.user:id,name', 'academicYear:id,name',
                'division.course:id,code', 'division.semester:id,number',
            ]);
    }

    protected function columns(): array
    {
        return [
            Column::make('subject.code', 'Code')->searchable(),
            Column::make('subject.name', 'Subject')->searchable(),
            Column::make('division', 'Division')->format(fn (Model $a): string => $a instanceof SubjectAllocation ? $a->division->label() : ''),
            Column::make('batch', 'Batch')->format(fn (Model $a): string => $a instanceof SubjectAllocation && $a->batch !== null ? $a->batch->name : 'Whole division'),
            Column::make('faculty.user.name', 'Faculty')->searchable(),
            Column::make('academicYear.name', 'Year'),
            $this->actionsColumn(),
        ];
    }

    protected function filters(): array
    {
        $filters = [
            Filter::make('academic_year_id', 'Year', AcademicYear::options()),
            Filter::make('division_id', 'Division', Division::options($this->selectedYear())),
        ];

        // The faculty list is for people who manage allocations; others only see their own scope.
        if ($this->actor()->can('academic.manage')) {
            $filters[] = Filter::make('faculty_id', 'Faculty', Faculty::options());
        }

        return $filters;
    }

    protected function formData(): array
    {
        $divisionId = (int) $this->form->division_id;
        $division = $divisionId === 0 ? null : Division::query()->find($divisionId);
        $creating = $this->editingId === null;

        return [
            'divisions' => Division::options($division === null ? $this->selectedYear() : $division->academic_year_id, activeOnly: $creating),
            'subjects' => $division === null ? [] : Subject::query()
                ->where('course_id', $division->course_id)->where('semester_id', $division->semester_id)
                ->when($creating, fn (Builder $q) => $q->where('is_active', true))
                ->orderBy('code')->get(['id', 'code', 'name'])
                ->mapWithKeys(fn (Subject $s): array => [$s->id => $s->label()])->all(),
            'batches' => $division === null ? [] : Batch::query()->where('division_id', $division->id)->orderBy('name')->pluck('name', 'id')->all(),
            'faculty' => Faculty::options(),
        ];
    }

    private function selectedYear(): ?int
    {
        $year = $this->filters['academic_year_id'] ?? '';

        return $year === '' ? $this->contextYearId() : (int) $year;
    }

    protected function hasActiveFlag(): bool
    {
        return false;
    }

    protected function defaultSort(): string
    {
        return 'division_id';
    }

    protected function noun(): string
    {
        return 'allocation';
    }

    protected function description(): string
    {
        return 'Who teaches which subject to which division or batch. One faculty per subject, division and batch each year.';
    }

    protected function formView(): string
    {
        return 'livewire.academic.forms.subject-allocation';
    }

    protected function title(): string
    {
        return 'Subject Allocation';
    }

    protected function emptyMessage(): string
    {
        return 'No subject allocations found.';
    }
}
