<?php

declare(strict_types=1);

namespace App\Livewire\Exams;

use App\Enums\ExamStatus;
use App\Enums\ExamType;
use App\Exceptions\Domain\DomainException;
use App\Livewire\Exams\Forms\ScheduleForm;
use App\Models\Exam;
use App\Models\ExamSchedule;
use App\Models\HallTicket;
use App\Models\Room;
use App\Models\Subject;
use App\Models\User;
use App\Services\Exams\ExamScheduleService;
use App\Services\Exams\ExamService;
use App\Services\Exams\HallTicketService;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Exam command center (Module 10/11): Schedule, status workflow, Hall tickets
 * (5A), and Mark sheets + Results (added in 5B).
 */
final class ExamShow extends Component
{
    public const SCHEDULE_MODAL = 'schedule-paper';

    public const OVERRIDE_MODAL = 'override-ticket';

    #[Locked]
    public int $examId;

    #[Url]
    public string $tab = 'schedule';

    public ScheduleForm $scheduleForm;

    #[Locked]
    public ?int $editingScheduleId = null;

    #[Locked]
    public ?int $overrideTicketId = null;

    public string $overrideReason = '';

    public function mount(Exam $exam): void
    {
        $this->authorize('manage', $exam);
        $this->examId = $exam->id;
        if (! in_array($this->tab, ['schedule', 'hall-tickets'], true)) {
            $this->tab = 'schedule';
        }
    }

    public function advanceStatus(string $status, ExamService $exams): void
    {
        $exam = $this->exam();
        $this->authorize('manage', $exam);
        $target = ExamStatus::tryFrom($status);
        abort_if($target === null, 404);

        try {
            $exams->transition($exam, $target, $this->actor());
            Toast::success('Exam moved to '.$target->label().'.', $this);
        } catch (DomainException $e) {
            Toast::error($e->getMessage(), $this);
        }
    }

    public function startSchedule(?int $scheduleId = null): void
    {
        $exam = $this->exam();
        $this->authorize('manage', $exam);

        $schedule = $scheduleId !== null
            ? ExamSchedule::query()->where('exam_id', $exam->id)->findOrFail($scheduleId)
            : null;

        $this->editingScheduleId = $schedule?->id;
        $this->scheduleForm->setTarget($exam, $schedule);
        $this->dispatch('open-modal', name: self::SCHEDULE_MODAL);
    }

    public function updatedScheduleFormSubjectId(): void
    {
        if ($this->scheduleForm->subject_id === '' || $this->editingScheduleId !== null) {
            return;
        }

        $exam = $this->exam();
        $subject = Subject::query()->find((int) $this->scheduleForm->subject_id);

        if ($subject !== null) {
            $this->scheduleForm->max_marks = (string) ($exam->type->producesResult() ? $subject->external_max : $subject->internal_max);
        }
    }

    public function saveSchedule(): void
    {
        $exam = $this->exam();
        $this->authorize('manage', $exam);

        try {
            $this->scheduleForm->submit();
        } catch (DomainException $e) {
            $this->addError('scheduleForm.subject_id', $e->getMessage());
            Toast::error($e->getMessage(), $this);

            return;
        }

        $this->editingScheduleId = null;
        $this->dispatch('close-modal', name: self::SCHEDULE_MODAL);
    }

    public function deleteSchedule(int $scheduleId, ExamScheduleService $schedules): void
    {
        $exam = $this->exam();
        $this->authorize('manage', $exam);
        $schedule = ExamSchedule::query()->where('exam_id', $exam->id)->findOrFail($scheduleId);

        try {
            $schedules->delete($schedule);
            Toast::success('Paper removed from schedule.', $this);
        } catch (DomainException $e) {
            Toast::error($e->getMessage(), $this);
        }
    }

    public function generateHallTickets(HallTicketService $tickets): void
    {
        $exam = $this->exam();
        $this->authorize('manage', $exam);

        try {
            $summary = $tickets->generate($exam);
            $this->tab = 'hall-tickets';
            Toast::success(sprintf(
                '%d hall ticket(s) created (%d blocked), %d skipped.',
                $summary['created'],
                $summary['blocked'],
                $summary['skipped'],
            ), $this);
        } catch (DomainException $e) {
            Toast::error($e->getMessage(), $this);
        }
    }

    public function startOverride(int $ticketId): void
    {
        $ticket = HallTicket::query()->where('exam_id', $this->examId)->findOrFail($ticketId);
        $this->authorize('override', $ticket);
        $this->overrideTicketId = $ticket->id;
        $this->overrideReason = '';
        $this->resetValidation('overrideReason');
        $this->dispatch('open-modal', name: self::OVERRIDE_MODAL);
    }

    public function saveOverride(HallTicketService $tickets): void
    {
        $ticket = HallTicket::query()->where('exam_id', $this->examId)->findOrFail((int) $this->overrideTicketId);
        $this->authorize('override', $ticket);
        $this->validate(['overrideReason' => ['required', 'string', 'min:3', 'max:500']]);

        try {
            $tickets->override($ticket, $this->overrideReason, $this->actor());
        } catch (DomainException $e) {
            $this->addError('overrideReason', $e->getMessage());

            return;
        }

        $this->overrideTicketId = null;
        $this->overrideReason = '';
        $this->dispatch('close-modal', name: self::OVERRIDE_MODAL);
        Toast::success('Hall ticket override approved and issued.', $this);
    }

    private function exam(): Exam
    {
        return Exam::query()
            ->with(['academicYear:id,name', 'semester.course:id,code,name,department_id'])
            ->findOrFail($this->examId);
    }

    private function actor(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }

    public function render(ExamService $exams): View
    {
        $exam = $this->exam();
        $schedules = $exam->schedules()->with(['subject:id,code,name,internal_max,external_max', 'room:id,name,capacity'])->get();
        $tickets = $this->tab === 'hall-tickets'
            ? $exam->hallTickets()->with(['student.user:id,name', 'overriddenBy:id,name'])->orderBy('ticket_no')->get()
            : collect();

        $subjectQuery = Subject::query()
            ->where('semester_id', $exam->semester_id)
            ->where('is_active', true)
            ->orderBy('code');

        if ($exam->type === ExamType::Supplementary) {
            $failedIds = $exams->failedSubjectIds($exam->semester_id);
            $subjectQuery->whereIn('id', $failedIds === [] ? [0] : $failedIds);
        }

        return view('livewire.exams.show', [
            'exam' => $exam,
            'schedules' => $schedules,
            'tickets' => $tickets,
            'subjects' => $subjectQuery->get()->mapWithKeys(fn (Subject $s): array => [$s->id => $s->label()])->all(),
            'rooms' => Room::query()->where('is_active', true)->orderBy('name')->get()->mapWithKeys(fn (Room $r): array => [$r->id => $r->name.' (cap '.$r->capacity.')'])->all(),
            'canOverride' => $this->actor()->can('override', new HallTicket),
        ])->title($exam->name);
    }
}
