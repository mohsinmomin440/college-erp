<?php

declare(strict_types=1);

namespace App\Livewire\Students;

use App\Enums\StudentStatus;
use App\Livewire\Base\BaseDataTable;
use App\Livewire\Base\Table\Column;
use App\Livewire\Base\Table\Filter;
use App\Models\Course;
use App\Models\Division;
use App\Models\Student;
use App\Models\User;
use App\Support\AcademicContext;
use App\Support\DataMask;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Student list, scoped by Student::visibleTo (Admin/Accountant all, HOD
 * department, Faculty taught divisions, Parent own children).
 *
 * @extends BaseDataTable<Student>
 */
final class StudentIndex extends BaseDataTable
{
    public function mount(): void
    {
        $this->authorize('viewAny', Student::class);
        parent::mount();
    }

    protected function query(): Builder
    {
        /** @var User $user */
        $user = auth()->user();

        return Student::query()->visibleTo($user)
            ->with(['user:id,name,email', 'course:id,code', 'currentSemester:id,number', 'division:id,name']);
    }

    protected function columns(): array
    {
        /** @var User $actor */
        $actor = auth()->user();
        $full = DataMask::canSeeFullPersonalData($actor);

        return [
            Column::make('enrollment_no', 'Enrollment no.')->sortable()->searchable(),
            Column::make('user.name', 'Name')->searchable(),
            Column::make('phone', 'Mobile')->searchable($full)->format(fn (Model $s): string => $s instanceof Student
                ? ($full ? ($s->phone ?? '—') : DataMask::phone($s->phone))
                : '—'),
            Column::make('user.email', 'Email')->searchable($full)->format(fn (Model $s): string => $s instanceof Student
                ? ($full ? ($s->user->email ?? '—') : DataMask::email($s->user->email))
                : '—'),
            Column::make('course', 'Course · Sem')->format(fn (Model $s): string => $s instanceof Student ? $s->course->code.' · '.$s->currentSemester->number : ''),
            Column::make('division.name', 'Div'),
            Column::make('category', 'Category')->format(fn (Model $s): string => $s->getAttribute('category')->label()),
            Column::make('status', 'Status')->html()->format(fn (Model $s): string => view('partials.badge', [
                'color' => $s->getAttribute('status')->color(), 'text' => $s->getAttribute('status')->label(),
            ])->render()),
            Column::make('actions', '')->html()->alignRight()->format(fn (Model $s): string => '<a href="'.e(route('students.show', $s)).'" wire:navigate class="rounded-lg px-2 py-1 text-xs font-medium text-indigo-600 hover:bg-indigo-50 dark:hover:bg-slate-800">View</a>'),
        ];
    }

    protected function filters(): array
    {
        $year = app(AcademicContext::class)->yearId();

        return [
            Filter::make('course_id', 'Course', Course::options()),
            Filter::make('division_id', 'Division', Division::options($year)),
            Filter::make('status', 'Status', StudentStatus::options()),
        ];
    }

    protected function defaultSort(): string
    {
        return 'enrollment_no';
    }

    protected function emptyMessage(): string
    {
        return 'No students found.';
    }

    protected function view(): string
    {
        return 'livewire.students.index';
    }

    protected function title(): string
    {
        return 'Students';
    }
}
