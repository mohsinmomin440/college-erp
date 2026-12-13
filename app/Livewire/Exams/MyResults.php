<?php

declare(strict_types=1);

namespace App\Livewire\Exams;

use App\Enums\RoleName;
use App\Exceptions\Domain\DomainException;
use App\Models\CgpaSnapshot;
use App\Models\HallTicket;
use App\Models\Mark;
use App\Models\Result;
use App\Models\RevaluationRequest;
use App\Models\Student;
use App\Models\User;
use App\Services\Core\SettingsService;
use App\Services\Exams\RevaluationService;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Student / Parent portal for published results, marksheet PDFs, revaluation
 * requests, and issued hall tickets (/results/me).
 */
final class MyResults extends Component
{
    public const REVAL_MODAL = 'request-revaluation';

    #[Url]
    public string $student_id = '';

    #[Locked]
    public ?int $revalResultId = null;

    #[Locked]
    public ?int $revalSubjectId = null;

    public string $revalReason = '';

    public function mount(): void
    {
        abort_unless($this->actor()->can('results.view'), 403);
        $children = $this->accessibleStudents();

        if ($children->isNotEmpty() && ($this->student_id === '' || ! $children->contains('id', (int) $this->student_id))) {
            $this->student_id = (string) $children->first()->id;
        }
    }

    public function startRevaluation(int $resultId, int $subjectId): void
    {
        $result = Result::query()->findOrFail($resultId);
        $this->authorize('create', [RevaluationRequest::class, $result]);
        $this->revalResultId = $result->id;
        $this->revalSubjectId = $subjectId;
        $this->revalReason = '';
        $this->resetValidation('revalReason');
        $this->dispatch('open-modal', name: self::REVAL_MODAL);
    }

    public function submitRevaluation(RevaluationService $revaluations): void
    {
        $result = Result::query()->findOrFail((int) $this->revalResultId);
        $this->authorize('create', [RevaluationRequest::class, $result]);
        $this->validate(['revalReason' => ['required', 'string', 'min:3', 'max:500']]);

        try {
            $revaluations->request($result, (int) $this->revalSubjectId, $this->revalReason, $this->actor());
        } catch (DomainException $e) {
            $this->addError('revalReason', $e->getMessage());

            return;
        }

        $this->revalResultId = null;
        $this->revalSubjectId = null;
        $this->revalReason = '';
        $this->dispatch('close-modal', name: self::REVAL_MODAL);
        Toast::success(__('Revaluation request submitted.'), $this);
    }

    /** @return Collection<int, Student> */
    private function accessibleStudents(): Collection
    {
        $user = $this->actor();

        return Student::query()
            ->with(['user:id,name', 'course:id,code,name'])
            ->where(function ($q) use ($user): void {
                if ($user->hasRole(RoleName::Student->value)) {
                    $q->orWhere('user_id', $user->id);
                }

                if ($user->hasRole(RoleName::Parent->value)) {
                    $q->orWhereHas('guardians', fn ($g) => $g->where('guardians.user_id', $user->id));
                }
            })
            ->orderBy('enrollment_no')
            ->get();
    }

    private function actor(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }

    public function render(SettingsService $settings): View
    {
        $students = $this->accessibleStudents();
        $selected = $students->firstWhere('id', (int) $this->student_id) ?? $students->first();

        $results = $selected === null
            ? collect()
            : Result::query()
                ->visibleTo($this->actor())
                ->where('student_id', $selected->id)
                ->with(['exam.academicYear:id,name', 'semester:id,number,name', 'subjects.subject:id,code,name'])
                ->orderByDesc('published_at')
                ->orderByDesc('id')
                ->get();

        $snapshots = $selected === null
            ? collect()
            : CgpaSnapshot::query()->where('student_id', $selected->id)->get()->keyBy('semester_id');

        $tickets = $selected === null
            ? collect()
            : HallTicket::query()
                ->where('student_id', $selected->id)
                ->whereNotNull('issued_at')
                ->with(['exam.academicYear:id,name', 'exam.semester:id,name'])
                ->orderByDesc('issued_at')
                ->get();

        $revaluations = $selected === null
            ? collect()
            : RevaluationRequest::query()
                ->where('student_id', $selected->id)
                ->get()
                ->keyBy(fn (RevaluationRequest $r): string => $r->exam_id.':'.$r->subject_id);

        $examinedKeys = $selected === null
            ? []
            : Mark::query()
                ->where('student_id', $selected->id)
                ->whereIn('exam_id', $results->pluck('exam_id'))
                ->get(['exam_id', 'subject_id'])
                ->mapWithKeys(fn (Mark $m): array => [$m->exam_id.':'.$m->subject_id => true])
                ->all();

        return view('livewire.exams.my-results', [
            'students' => $students,
            'selected' => $selected,
            'results' => $results,
            'snapshots' => $snapshots,
            'tickets' => $tickets,
            'revaluations' => $revaluations,
            'examinedKeys' => $examinedKeys,
            'windowDays' => $settings->int('exams.revaluation_window_days', 15),
        ])->title(__('My Results & Hall Tickets'));
    }
}
