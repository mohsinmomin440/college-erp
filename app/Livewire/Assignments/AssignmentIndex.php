<?php

declare(strict_types=1);

namespace App\Livewire\Assignments;

use App\Exceptions\Domain\DomainException;
use App\Livewire\Assignments\Forms\AssignmentForm;
use App\Livewire\Base\BaseDataTable;
use App\Livewire\Base\Table\Column;
use App\Livewire\Base\Table\Filter;
use App\Models\AcademicYear;
use App\Models\Assignment;
use App\Models\SubjectAllocation;
use App\Models\User;
use App\Services\Assignments\AssignmentService;
use App\Support\Toast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;
use Livewire\WithFileUploads;
use LogicException;

/**
 * Assignments overview & management (/assignments):
 * - Admin / HOD: read-only visibility across all / department allocations.
 * - Faculty: CRUD + grading on own SubjectAllocations.
 *
 * @extends BaseDataTable<Assignment>
 */
final class AssignmentIndex extends BaseDataTable
{
    use WithFileUploads;

    public const MODAL = 'assignment-form';

    public AssignmentForm $form;

    #[Locked]
    public ?int $editingId = null;

    public function mount(): void
    {
        $this->authorize('viewAny', Assignment::class);
        parent::mount();

        if ($this->sortField === '') {
            $this->sortDirection = 'desc';
        }
    }

    public function create(): void
    {
        $this->authorize('create', Assignment::class);
        $this->editingId = null;
        $this->form->setAssignment(null);
        $this->dispatch('open-modal', name: self::MODAL);
    }

    public function edit(int $id): void
    {
        $assignment = Assignment::query()->findOrFail($id);
        $this->authorize('update', $assignment);
        $this->editingId = $assignment->id;
        $this->form->setAssignment($assignment);
        $this->dispatch('open-modal', name: self::MODAL);
    }

    public function save(): void
    {
        if ($this->editingId !== null) {
            $assignment = Assignment::query()->findOrFail($this->editingId);
            $this->authorize('update', $assignment);
        } else {
            $this->authorize('create', Assignment::class);
            $allocation = SubjectAllocation::query()->findOrFail((int) $this->form->subject_allocation_id);
            $this->authorize('createForAllocation', [Assignment::class, $allocation]);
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

    public function delete(int $id, AssignmentService $assignments): void
    {
        $assignment = Assignment::query()->findOrFail($id);
        $this->authorize('delete', $assignment);

        try {
            $assignments->delete($assignment, $this->actor());
            Toast::success('Assignment deleted.', $this);
        } catch (DomainException $e) {
            Toast::error($e->getMessage(), $this);
        }
    }

    protected function query(): Builder
    {
        return Assignment::query()
            ->visibleTo($this->actor())
            ->with([
                'allocation.subject:id,code,name',
                'allocation.division:id,course_id,semester_id,name',
                'allocation.division.course:id,code',
                'allocation.division.semester:id,number',
                'allocation.batch:id,name',
                'allocation.faculty.user:id,name',
            ])
            ->withCount('submissions');
    }

    protected function columns(): array
    {
        $a = fn (Model $m): Assignment => $m instanceof Assignment ? $m : throw new LogicException;
        $dt = (string) config('erp.formats.datetime');

        return [
            Column::make('title', 'Title')->sortable()->searchable()->html()->format(function (Model $m) use ($a): string {
                $item = $a($m);

                return '<a href="'.e(route('assignments.show', $item)).'" wire:navigate class="font-medium text-indigo-600 hover:underline dark:text-indigo-400">'
                    .e($item->title).'</a>';
            }),
            Column::make('subject', 'Subject & Division')->format(function (Model $m) use ($a): string {
                $alloc = $a($m)->allocation;
                $batch = $alloc->batch !== null ? ' ('.$alloc->batch->name.')' : '';

                return $alloc->subject->label().' — '.$alloc->division->label().$batch;
            }),
            Column::make('faculty', 'Faculty')->format(fn (Model $m): string => $a($m)->allocation->faculty->user->name),
            Column::make('due_at', 'Due')->sortable()->format(fn (Model $m): string => $a($m)->due_at->format($dt)),
            Column::make('max_marks', 'Max marks')->alignRight(),
            Column::make('submissions_count', 'Submissions')->alignRight(),
            Column::make('status', 'Status')->html()->format(function (Model $m) use ($a): string {
                $item = $a($m);

                return view('partials.badge', $item->isPastDue()
                    ? ['color' => 'amber', 'text' => 'Past due']
                    : ['color' => 'emerald', 'text' => 'Open'])->render();
            }),
            Column::make('actions', '')->html()->alignRight()->format(
                fn (Model $m): string => view('livewire.assignments._index-actions', ['assignment' => $a($m)])->render()
            ),
        ];
    }

    protected function filters(): array
    {
        return [
            Filter::make('status', 'Status', [
                'open' => 'Open',
                'past_due' => 'Past due',
            ])->using(function (Builder $q, string $value): void {
                match ($value) {
                    'open' => $q->where('due_at', '>=', now()),
                    'past_due' => $q->where('due_at', '<', now()),
                    default => null,
                };
            }),
        ];
    }

    protected function defaultSort(): string
    {
        return 'due_at';
    }

    protected function emptyMessage(): string
    {
        return 'No assignments found.';
    }

    protected function view(): string
    {
        return 'livewire.assignments.index';
    }

    protected function title(): string
    {
        return 'Assignments';
    }

    /** @return array<string, mixed> */
    protected function extraViewData(): array
    {
        $actor = $this->actor();
        $canCreate = $actor->can('create', Assignment::class);

        return [
            'modal' => self::MODAL,
            'editing' => $this->editingId !== null,
            'canCreate' => $canCreate,
            'allocationOptions' => $canCreate ? $this->ownAllocationOptions($actor) : [],
        ];
    }

    /** @return array<int, string> */
    private function ownAllocationOptions(User $actor): array
    {
        $yearId = AcademicYear::current()?->id;
        $facultyId = $actor->faculty()->value('id');

        if ($yearId === null || $facultyId === null) {
            return [];
        }

        return SubjectAllocation::query()
            ->with(['subject:id,code,name', 'division:id,course_id,semester_id,name', 'division.course:id,code', 'division.semester:id,number', 'batch:id,name'])
            ->where('academic_year_id', $yearId)
            ->where('faculty_id', $facultyId)
            ->orderBy('subject_id')
            ->orderBy('division_id')
            ->get()
            ->mapWithKeys(function (SubjectAllocation $alloc): array {
                $batch = $alloc->batch !== null ? ' ('.$alloc->batch->name.')' : '';

                return [$alloc->id => $alloc->subject->label().' — '.$alloc->division->label().$batch];
            })
            ->all();
    }

    private function actor(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
