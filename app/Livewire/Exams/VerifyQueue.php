<?php

declare(strict_types=1);

namespace App\Livewire\Exams;

use App\Enums\MarkStatus;
use App\Models\MarkSheet;
use App\Models\User;
use App\Policies\TimetablePolicy;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

/** HOD verification queue (/marks/verify). */
final class VerifyQueue extends Component
{
    #[Url]
    public string $status = MarkStatus::Submitted->value;

    public function mount(): void
    {
        abort_unless($this->actor()->can('marks.verify'), 403);
    }

    private function actor(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }

    public function render(): View
    {
        $deptIds = TimetablePolicy::hodDepartmentIds($this->actor());
        $filterStatus = MarkStatus::tryFrom($this->status);

        $sheets = MarkSheet::query()
            ->with(['exam:id,name,type,status', 'subject.course:id,code,department_id', 'division.course:id,code', 'division.semester:id,number', 'submitter:id,name'])
            ->whereHas('subject.course', fn ($q) => $q->whereIn('department_id', $deptIds === [] ? [0] : $deptIds))
            ->when($filterStatus !== null, fn ($q) => $q->where('status', $filterStatus))
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->get();

        return view('livewire.exams.verify-queue', [
            'sheets' => $sheets,
            'statuses' => MarkStatus::options(),
        ])->title('Verify Marks');
    }
}
