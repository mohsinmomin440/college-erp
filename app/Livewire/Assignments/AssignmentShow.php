<?php

declare(strict_types=1);

namespace App\Livewire\Assignments;

use App\Exceptions\Domain\AssignmentException;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\User;
use App\Services\Assignments\AssignmentService;
use App\Services\Assignments\SubmissionService;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Assignment detail + full student roster + submission download & grading (/assignments/{assignment}).
 */
final class AssignmentShow extends Component
{
    public const GRADE_MODAL = 'grade-submission';

    #[Locked]
    public int $assignmentId;

    #[Locked]
    public ?int $gradingSubmissionId = null;

    public string $marks = '';

    public string $feedback = '';

    public function mount(Assignment $assignment): void
    {
        $this->authorize('view', $assignment);
        $this->assignmentId = $assignment->id;
    }

    public function openGrade(int $submissionId): void
    {
        $assignment = $this->loadAssignment();
        $this->authorize('grade', $assignment);

        $submission = AssignmentSubmission::query()
            ->where('assignment_id', $assignment->id)
            ->with('student.user:id,name')
            ->findOrFail($submissionId);

        $this->resetValidation();
        $this->gradingSubmissionId = $submission->id;
        $this->marks = $submission->marks !== null ? (string) $submission->marks : '';
        $this->feedback = $submission->feedback ?? '';
        $this->dispatch('open-modal', name: self::GRADE_MODAL);
    }

    public function saveGrade(SubmissionService $submissions): void
    {
        if ($this->gradingSubmissionId === null) {
            return;
        }

        $assignment = $this->loadAssignment();
        $this->authorize('grade', $assignment);

        $submission = AssignmentSubmission::query()
            ->where('assignment_id', $assignment->id)
            ->findOrFail($this->gradingSubmissionId);

        try {
            $submissions->grade($submission, $this->marks, $this->feedback, $this->actor());
        } catch (AssignmentException $e) {
            $this->addError('marks', $e->getMessage());
            Toast::error($e->getMessage(), $this);

            return;
        }

        $this->gradingSubmissionId = null;
        $this->marks = '';
        $this->feedback = '';
        $this->dispatch('close-modal', name: self::GRADE_MODAL);
        Toast::success(__('Submission graded.'), $this);
    }

    public function render(AssignmentService $assignments): View
    {
        $assignment = $this->loadAssignment();
        $roster = $assignments->roster($assignment);

        $submissions = AssignmentSubmission::query()
            ->where('assignment_id', $assignment->id)
            ->with(['upload:id,original_name,size', 'grader:id,name'])
            ->get()
            ->keyBy('student_id');

        $gradingSubmission = $this->gradingSubmissionId !== null
            ? $submissions->firstWhere('id', $this->gradingSubmissionId)
            : null;
        $gradingStudent = $gradingSubmission !== null
            ? $roster->firstWhere('id', $gradingSubmission->student_id)
            : null;

        return view('livewire.assignments.show', [
            'assignment' => $assignment,
            'roster' => $roster,
            'submissions' => $submissions,
            'submittedCount' => $submissions->count(),
            'gradedCount' => $submissions->filter(fn (AssignmentSubmission $s): bool => $s->isGraded())->count(),
            'lateCount' => $submissions->filter(fn (AssignmentSubmission $s): bool => $s->is_late)->count(),
            'canGrade' => $this->actor()->can('grade', $assignment),
            'gradingStudentName' => $gradingStudent?->user->name,
        ])->title($assignment->title);
    }

    private function loadAssignment(): Assignment
    {
        return Assignment::query()
            ->with([
                'allocation.subject:id,code,name',
                'allocation.division:id,course_id,semester_id,name',
                'allocation.division.course:id,code',
                'allocation.division.semester:id,number',
                'allocation.batch:id,name',
                'allocation.faculty.user:id,name',
                'attachment:id,original_name,size',
            ])
            ->findOrFail($this->assignmentId);
    }

    private function actor(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
