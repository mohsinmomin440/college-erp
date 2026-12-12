<?php

declare(strict_types=1);

namespace App\Livewire\Exams;

use App\Enums\MarkStatus;
use App\Models\MarkSheet;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/** Faculty view of mark sheets allocated to them (/marks). */
final class MarksIndex extends Component
{
    public function mount(): void
    {
        abort_unless($this->actor()->can('marks.enter'), 403);
    }

    private function actor(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }

    public function render(): View
    {
        $sheets = MarkSheet::query()
            ->visibleTo($this->actor())
            ->with(['exam.academicYear:id,name', 'subject:id,code,name', 'division.course:id,code', 'division.semester:id,number'])
            ->withCount('marks')
            ->orderByDesc('id')
            ->get()
            ->filter(fn (MarkSheet $sheet): bool => $this->actor()->can('enter', $sheet));

        return view('livewire.exams.marks-index', [
            'sheets' => $sheets,
            'editableStatuses' => [MarkStatus::Draft, MarkStatus::Returned],
        ])->title('My Mark Sheets');
    }
}
