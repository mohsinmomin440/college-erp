<?php

declare(strict_types=1);

namespace App\Livewire\Exams;

use App\Enums\RevaluationStatus;
use App\Enums\RoleName;
use App\Exceptions\Domain\DomainException;
use App\Models\RevaluationRequest;
use App\Models\User;
use App\Policies\TimetablePolicy;
use App\Services\Exams\RevaluationService;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/** HOD / Admin revaluation queue (/revaluations). */
final class RevaluationQueue extends Component
{
    public const REJECT_MODAL = 'reject-revaluation';

    public const COMPLETE_MODAL = 'complete-revaluation';

    #[Url]
    public string $status = RevaluationStatus::Requested->value;

    #[Locked]
    public ?int $activeRequestId = null;

    public string $rejectRemarks = '';

    public string $newExternal = '';

    public string $completeRemarks = '';

    public function mount(): void
    {
        abort_unless($this->actor()->canAny(['exams.manage', 'marks.verify']), 403);
    }

    public function startReject(int $id): void
    {
        $req = RevaluationRequest::query()->findOrFail($id);
        $this->authorize('decide', $req);
        $this->activeRequestId = $req->id;
        $this->rejectRemarks = '';
        $this->resetValidation('rejectRemarks');
        $this->dispatch('open-modal', name: self::REJECT_MODAL);
    }

    public function confirmReject(RevaluationService $revaluations): void
    {
        $req = RevaluationRequest::query()->findOrFail((int) $this->activeRequestId);
        $this->authorize('decide', $req);
        $this->validate(['rejectRemarks' => ['required', 'string', 'min:3', 'max:500']]);

        try {
            $revaluations->reject($req, $this->rejectRemarks, $this->actor());
        } catch (DomainException $e) {
            $this->addError('rejectRemarks', $e->getMessage());

            return;
        }

        $this->activeRequestId = null;
        $this->dispatch('close-modal', name: self::REJECT_MODAL);
        Toast::success('Revaluation request rejected.', $this);
    }

    public function startComplete(int $id): void
    {
        $req = RevaluationRequest::query()->findOrFail($id);
        $this->authorize('decide', $req);
        $this->activeRequestId = $req->id;
        $this->newExternal = $req->old_external !== null ? (string) $req->old_external : '';
        $this->completeRemarks = '';
        $this->resetValidation(['newExternal', 'completeRemarks']);
        $this->dispatch('open-modal', name: self::COMPLETE_MODAL);
    }

    public function confirmComplete(RevaluationService $revaluations): void
    {
        $req = RevaluationRequest::query()->findOrFail((int) $this->activeRequestId);
        $this->authorize('decide', $req);
        $this->validate([
            'newExternal' => ['required', 'regex:/^\d+(\.\d{1,2})?$/'],
            'completeRemarks' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        try {
            $revaluations->complete($req, $this->newExternal, $this->completeRemarks, $this->actor());
        } catch (DomainException $e) {
            $this->addError('newExternal', $e->getMessage());

            return;
        }

        $this->activeRequestId = null;
        $this->dispatch('close-modal', name: self::COMPLETE_MODAL);
        Toast::success('Revaluation completed.', $this);
    }

    private function actor(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }

    public function render(): View
    {
        $actor = $this->actor();
        $isAdmin = $actor->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value]);
        $deptIds = $isAdmin ? null : TimetablePolicy::hodDepartmentIds($actor);
        $filterStatus = RevaluationStatus::tryFrom($this->status);

        $requests = RevaluationRequest::query()
            ->with(['student.user:id,name', 'exam:id,name', 'subject:id,code,name,external_max,course_id', 'decider:id,name'])
            ->when($deptIds !== null, fn ($q) => $q->whereHas('subject.course', fn ($c) => $c->whereIn('department_id', $deptIds === [] ? [0] : $deptIds)))
            ->when($filterStatus !== null, fn ($q) => $q->where('status', $filterStatus))
            ->latest('id')
            ->get();

        return view('livewire.exams.revaluations', [
            'requests' => $requests,
            'statuses' => RevaluationStatus::options(),
        ])->title('Revaluation Requests');
    }
}
