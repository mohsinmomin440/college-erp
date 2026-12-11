<?php

declare(strict_types=1);

namespace App\Livewire\Academic;

use App\Enums\SubjectType;
use App\Livewire\Academic\Forms\MasterDataForm;
use App\Livewire\Academic\Forms\SubjectForm;
use App\Livewire\Base\Table\Column;
use App\Livewire\Base\Table\Filter;
use App\Models\Course;
use App\Models\Semester;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends MasterDataTable<Subject>
 */
final class SubjectIndex extends MasterDataTable
{
    public SubjectForm $form;

    public function updatedFormCourseId(): void
    {
        $this->form->semester_id = '';
    }

    protected function modelClass(): string
    {
        return Subject::class;
    }

    protected function form(): MasterDataForm
    {
        return $this->form;
    }

    protected function query(): Builder
    {
        return Subject::query()->with(['course:id,code', 'semester:id,number']);
    }

    protected function columns(): array
    {
        return [
            Column::make('code', 'Code')->sortable()->searchable(),
            Column::make('name', 'Name')->sortable()->searchable(),
            Column::make('semester', 'Course · Sem')->format(fn (Model $s): string => $s->getRelationValue('course')->code.' · '.$s->getRelationValue('semester')->number),
            Column::make('type', 'Type')->html()->format(fn (Model $s): string => view('partials.badge', ['color' => $s->getAttribute('type')->color(), 'text' => $s->getAttribute('type')->label()])->render()),
            Column::make('credits', 'Credits')->sortable()->alignRight(),
            Column::make('marks', 'Max (int + ext)')->alignRight()->format(fn (Model $s): string => $s->getAttribute('internal_max').' + '.$s->getAttribute('external_max')),
            $this->statusColumn(),
            $this->actionsColumn(),
        ];
    }

    protected function filters(): array
    {
        return [
            Filter::make('course_id', 'Course', Course::options()),
            Filter::make('semester_id', 'Semester', Semester::options(($this->filters['course_id'] ?? '') === '' ? null : (int) $this->filters['course_id'])),
            Filter::make('type', 'Type', SubjectType::options()),
        ];
    }

    protected function formData(): array
    {
        return [
            'courses' => Course::options(activeOnly: $this->editingId === null),
            'semesters' => $this->form->course_id === '' ? [] : Semester::options((int) $this->form->course_id),
            'types' => SubjectType::options(),
        ];
    }

    protected function defaultSort(): string
    {
        return 'code';
    }

    protected function noun(): string
    {
        return 'subject';
    }

    protected function description(): string
    {
        return 'Subject codes are unique across the college. Allocated subjects cannot be deleted.';
    }

    protected function formView(): string
    {
        return 'livewire.academic.forms.subject';
    }

    protected function title(): string
    {
        return 'Subjects';
    }
}
