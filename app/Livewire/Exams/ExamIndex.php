<?php

declare(strict_types=1);

namespace App\Livewire\Exams;

use App\Enums\ExamStatus;
use App\Enums\ExamType;
use App\Enums\RoleName;
use App\Exceptions\Domain\DomainException;
use App\Livewire\Base\BaseDataTable;
use App\Livewire\Base\Table\Column;
use App\Livewire\Base\Table\Filter;
use App\Livewire\Exams\Forms\ExamForm;
use App\Models\AcademicYear;
use App\Models\Exam;
use App\Models\Semester;
use App\Models\User;
use App\Policies\TimetablePolicy;
use App\Services\Exams\ExamService;
use App\Support\AcademicContext;
use App\Support\Toast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;
use LogicException;

/**
 * Exams list (Module 10): Admin sees all, HOD sees their department's courses.
 *
 * @extends BaseDataTable<Exam>
 */
final class ExamIndex extends BaseDataTable
{
    public const MODAL = 'exam-form';

    public ExamForm $form;

    #[Locked]
    public ?int $editingId = null;

    public function mount(): void
    {
        abort_unless($this->actor()->can('exams.manage'), 403);
        parent::mount();
        $this->filters['academic_year_id'] ??= (string) app(AcademicContext::class)->yearId();
    }

    public function create(): void
    {
        $this->authorize('create', Exam::class);
        $this->editingId = null;
        $this->form->setExam(null, app(AcademicContext::class)->yearId());
        $this->dispatch('open-modal', name: self::MODAL);
    }

    public function edit(int $id): void
    {
        $exam = Exam::query()->findOrFail($id);
        $this->authorize('update', $exam);
        $this->editingId = $exam->id;
        $this->form->setExam($exam);
        $this->dispatch('open-modal', name: self::MODAL);
    }

    public function save(): void
    {
        if ($this->editingId !== null) {
            $this->authorize('update', Exam::query()->findOrFail($this->editingId));
        } else {
            $this->authorize('create', Exam::class);
        }

        try {
            $this->form->submit();
        } catch (DomainException $e) {
            Toast::error($e->getMessage(), $this);

            return;
        }

        $this->editingId = null;
        $this->dispatch('close-modal', name: self::MODAL);
    }

    public function delete(int $id, ExamService $exams): void
    {
        $exam = Exam::query()->findOrFail($id);
        $this->authorize('delete', $exam);

        try {
            $exams->delete($exam);
            Toast::success('Exam deleted.', $this);
        } catch (DomainException $e) {
            Toast::error($e->getMessage(), $this);
        }
    }

    protected function query(): Builder
    {
        return Exam::query()
            ->visibleTo($this->actor())
            ->with(['academicYear:id,name', 'semester.course:id,code'])
            ->withCount(['schedules', 'hallTickets']);
    }

    protected function columns(): array
    {
        $e = fn (Model $m): Exam => $m instanceof Exam ? $m : throw new LogicException;
        $date = (string) config('erp.formats.date');

        return [
            Column::make('name', 'Exam')->sortable()->searchable(),
            Column::make('semester.course.code', 'Semester')->format(fn (Model $m): string => $e($m)->semester->course->code.' · '.$e($m)->semester->name),
            Column::make('academicYear.name', 'Year'),
            Column::make('type', 'Type')->html()->format(fn (Model $m): string => view('partials.badge', ['color' => $e($m)->type->color(), 'text' => $e($m)->type->label()])->render()),
            Column::make('start_date', 'Dates')->sortable()->format(fn (Model $m): string => $e($m)->start_date->format($date).' – '.$e($m)->end_date->format($date)),
            Column::make('schedules_count', 'Papers')->alignRight(),
            Column::make('status', 'Status')->html()->format(fn (Model $m): string => view('partials.badge', ['color' => $e($m)->status->color(), 'text' => $e($m)->status->label()])->render()),
            Column::make('actions', '')->html()->alignRight()->format(fn (Model $m): string => view('livewire.exams._exam-actions', ['exam' => $e($m)])->render()),
        ];
    }

    protected function filters(): array
    {
        return [
            Filter::make('academic_year_id', 'Year', AcademicYear::options()),
            Filter::make('semester_id', 'Semester', $this->semesterOptions(activeOnly: false)),
            Filter::make('type', 'Type', ExamType::options()),
            Filter::make('status', 'Status', ExamStatus::options()),
        ];
    }

    protected function defaultSort(): string
    {
        return 'start_date';
    }

    protected function emptyMessage(): string
    {
        return 'No exams found for the selected filters.';
    }

    protected function view(): string
    {
        return 'livewire.exams.index';
    }

    /** @return array<string, mixed> */
    protected function extraViewData(): array
    {
        return [
            'modal' => self::MODAL,
            'editing' => $this->editingId !== null,
            'years' => AcademicYear::options(activeOnly: $this->editingId === null),
            'semesters' => $this->semesterOptions(activeOnly: $this->editingId === null),
            'types' => ExamType::options(),
        ];
    }

    protected function title(): string
    {
        return 'Exams';
    }

    /** @return array<int, string> */
    private function semesterOptions(bool $activeOnly): array
    {
        $actor = $this->actor();
        $isAdmin = $actor->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value]);
        $deptIds = $isAdmin ? null : TimetablePolicy::hodDepartmentIds($actor);

        return Semester::query()
            ->with('course:id,code,department_id')
            ->when($activeOnly, fn (Builder $q) => $q->where('is_active', true)->whereHas('course', fn (Builder $c) => $c->where('is_active', true)))
            ->when($deptIds !== null, fn (Builder $q) => $q->whereHas('course', fn (Builder $c) => $c->whereIn('department_id', $deptIds)))
            ->orderBy('course_id')
            ->orderBy('number')
            ->get()
            ->mapWithKeys(fn (Semester $s): array => [$s->id => $s->course->code.' · '.$s->name])
            ->all();
    }

    private function actor(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
