<?php

declare(strict_types=1);

namespace App\Livewire\Assignments;

use App\Enums\StudentStatus;
use App\Exceptions\Domain\AssignmentException;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Student;
use App\Models\User;
use App\Services\Assignments\SubmissionService;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Student & Parent view of assignments (/assignments/me):
 * - Student: views due/submitted/graded/overdue items and submits/resubmits files.
 * - Parent: read-only child switcher (?student_id=) viewing linked child's assignments & marks.
 */
final class MyAssignments extends Component
{
    use WithFileUploads;

    public const SUBMIT_MODAL = 'submit-assignment';

    #[Url]
    public ?int $student_id = null;

    #[Url]
    public string $status = 'all';

    #[Locked]
    public ?int $submittingAssignmentId = null;

    /** @var UploadedFile|null */
    public $submissionFile = null;

    public function mount(): void
    {
        $actor = $this->actor();
        abort_unless($actor->canAny(['assignments.submit', 'assignments.view']), 403);

        if ($this->isParentViewer($actor)) {
            $this->resolveParentChild($actor);
        }
    }

    public function openSubmit(int $assignmentId): void
    {
        $assignment = Assignment::query()->findOrFail($assignmentId);
        $this->authorize('submit', $assignment);

        $this->resetValidation();
        $this->submissionFile = null;
        $this->submittingAssignmentId = $assignment->id;
        $this->dispatch('open-modal', name: self::SUBMIT_MODAL);
    }

    public function submitWork(SubmissionService $submissions): void
    {
        $actor = $this->actor();
        abort_if($this->submittingAssignmentId === null || $this->isParentViewer($actor), 403);

        $assignment = Assignment::query()->findOrFail($this->submittingAssignmentId);
        $this->authorize('submit', $assignment);

        $student = $this->resolveStudent($actor);
        abort_if($student === null, 403);

        $this->validate([
            'submissionFile' => ['required', 'file', 'mimes:pdf,doc,docx,zip,jpg,jpeg,png', 'max:10240'],
        ]);

        $file = $this->submissionFile;
        assert($file instanceof UploadedFile);

        try {
            $submissions->submit($assignment, $student, $file, $actor);
        } catch (AssignmentException $e) {
            $this->addError('submissionFile', $e->getMessage());
            Toast::error($e->getMessage(), $this);

            return;
        }

        $this->submissionFile = null;
        $this->submittingAssignmentId = null;
        $this->dispatch('close-modal', name: self::SUBMIT_MODAL);
        Toast::success(__('Assignment submitted.'), $this);
    }

    public function render(): View
    {
        $actor = $this->actor();
        $isParent = $this->isParentViewer($actor);
        $children = $isParent ? $this->linkedChildren($actor) : collect();
        $student = $isParent ? $this->resolveParentChild($actor, $children) : $this->resolveStudent($actor);

        $items = collect();

        if ($student !== null) {
            $all = Assignment::query()
                ->forStudent($student)
                ->with([
                    'allocation.subject:id,code,name',
                    'allocation.division:id,course_id,semester_id,name',
                    'allocation.division.course:id,code',
                    'allocation.division.semester:id,number',
                    'allocation.batch:id,name',
                    'allocation.faculty.user:id,name',
                    'attachment:id,original_name,size',
                    'submissions' => fn ($q) => $q->where('student_id', $student->id)->with('upload:id,original_name,size'),
                ])
                ->orderByDesc('due_at')
                ->get();

            $items = $all->map(function (Assignment $assignment) use ($isParent, $actor): array {
                /** @var AssignmentSubmission|null $submission */
                $submission = $assignment->submissions->first();
                $state = $this->stateFor($assignment, $submission);

                return [
                    'assignment' => $assignment,
                    'submission' => $submission,
                    'state' => $state,
                    'canSubmit' => ! $isParent && $this->canSubmitNow($assignment, $submission, $actor),
                ];
            });

            if (in_array($this->status, ['due', 'submitted', 'graded', 'overdue'], true)) {
                $items = $items->where('state', $this->status)->values();
            }
        }

        $submittingAssignment = $this->submittingAssignmentId !== null
            ? Assignment::query()->with('allocation.subject:id,code,name')->find($this->submittingAssignmentId)
            : null;

        return view('livewire.assignments.me', [
            'isParent' => $isParent,
            'children' => $children,
            'student' => $student,
            'items' => $items,
            'submittingAssignment' => $submittingAssignment,
        ])->title($isParent ? __('Child Assignments') : __('My Assignments'));
    }

    /** @return array{label: string, color: string} */
    public static function badgeForState(string $state): array
    {
        return match ($state) {
            'graded' => ['label' => __('Graded'), 'color' => 'emerald'],
            'submitted' => ['label' => __('Submitted'), 'color' => 'indigo'],
            'overdue' => ['label' => __('Overdue'), 'color' => 'rose'],
            default => ['label' => __('Due'), 'color' => 'amber'],
        };
    }

    private function stateFor(Assignment $assignment, ?AssignmentSubmission $submission): string
    {
        if ($submission !== null) {
            return $submission->isGraded() ? 'graded' : 'submitted';
        }

        return $assignment->isPastDue() ? 'overdue' : 'due';
    }

    private function canSubmitNow(Assignment $assignment, ?AssignmentSubmission $submission, User $actor): bool
    {
        if (! $actor->can('assignments.submit')) {
            return false;
        }

        if ($submission !== null && $submission->isGraded()) {
            return false;
        }

        if ($assignment->isPastDue()) {
            return $assignment->allow_late && $submission === null;
        }

        return true;
    }

    private function isParentViewer(User $actor): bool
    {
        return $actor->can('assignments.view') && ! $actor->can('assignments.submit');
    }

    private function resolveStudent(User $actor): ?Student
    {
        return Student::query()
            ->where('user_id', $actor->getKey())
            ->whereNotIn('status', [StudentStatus::Dropped->value, StudentStatus::TcIssued->value])
            ->with('user:id,name')
            ->first();
    }

    /** @return Collection<int, Student> */
    private function linkedChildren(User $actor): Collection
    {
        return Student::query()
            ->whereHas('guardians', fn (Builder $g) => $g->where('guardians.user_id', $actor->getKey()))
            ->whereNotIn('status', [StudentStatus::Dropped->value, StudentStatus::TcIssued->value])
            ->with('user:id,name')
            ->orderBy('enrollment_no')
            ->get();
    }

    /** @param  Collection<int, Student>|null  $children */
    private function resolveParentChild(User $actor, ?Collection $children = null): ?Student
    {
        $children ??= $this->linkedChildren($actor);

        if ($this->student_id !== null) {
            $match = $children->firstWhere('id', $this->student_id);
            abort_if($match === null, 403);

            return $match;
        }

        $first = $children->first();

        if ($first !== null) {
            $this->student_id = $first->id;
        }

        return $first;
    }

    private function actor(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
