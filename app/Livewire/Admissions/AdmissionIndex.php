<?php

declare(strict_types=1);

namespace App\Livewire\Admissions;

use App\Enums\AdmissionStatus;
use App\Livewire\Base\BaseDataTable;
use App\Livewire\Base\Table\Column;
use App\Livewire\Base\Table\Filter;
use App\Models\AcademicYear;
use App\Models\Admission;
use App\Models\Course;
use App\Support\AcademicContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends BaseDataTable<Admission>
 */
final class AdmissionIndex extends BaseDataTable
{
    public function mount(): void
    {
        $this->authorize('viewAny', Admission::class);
        parent::mount();

        if (! isset($this->filters['academic_year_id']) && ($year = app(AcademicContext::class)->yearId()) !== null) {
            $this->filters['academic_year_id'] = (string) $year;
        }
    }

    protected function query(): Builder
    {
        return Admission::query()->with('course:id,code')->withCount([
            'documents as pending_documents_count' => fn (Builder $q) => $q->where('status', 'pending'),
        ]);
    }

    protected function columns(): array
    {
        $date = (string) config('erp.formats.date');

        return [
            Column::make('application_no', 'Application')->sortable()->searchable(),
            Column::make('name', 'Applicant')->sortable()->searchable(),
            Column::make('phone', 'Mobile')->searchable(),
            Column::make('course.code', 'Course'),
            Column::make('previous_marks', 'Prev. %')->sortable()->alignRight(),
            Column::make('created_at', 'Applied')->sortable()->format(fn (Model $a): string => $a->getAttribute('created_at')->format($date)),
            Column::make('pending_documents_count', 'Docs to check')->alignRight(),
            Column::make('status', 'Status')->html()->format(fn (Model $a): string => view('partials.badge', [
                'color' => $a->getAttribute('status')->color(), 'text' => $a->getAttribute('status')->label(),
            ])->render()),
            Column::make('actions', '')->html()->alignRight()->format(fn (Model $a): string => '<a href="'.e(route('admissions.show', $a)).'" wire:navigate class="rounded-lg px-2 py-1 text-xs font-medium text-indigo-600 hover:bg-indigo-50 dark:hover:bg-slate-800">Review</a>'),
        ];
    }

    protected function filters(): array
    {
        return [
            Filter::make('academic_year_id', 'Year', AcademicYear::options()),
            Filter::make('course_id', 'Course', Course::options()),
            Filter::make('status', 'Status', AdmissionStatus::options()),
        ];
    }

    protected function defaultSort(): string
    {
        return 'created_at';
    }

    protected function emptyMessage(): string
    {
        return 'No applications found.';
    }

    protected function view(): string
    {
        return 'livewire.admissions.index';
    }

    protected function title(): string
    {
        return 'Admissions';
    }
}
