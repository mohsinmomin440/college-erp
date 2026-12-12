<?php

declare(strict_types=1);

namespace App\Livewire\Exams;

use App\Enums\RoleName;
use App\Models\CgpaSnapshot;
use App\Models\HallTicket;
use App\Models\Result;
use App\Models\Student;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Student / Parent portal for published results, marksheet PDFs, and issued
 * hall tickets (/results/me). Unpublished and withheld results are never shown.
 */
final class MyResults extends Component
{
    #[Url]
    public string $student_id = '';

    public function mount(): void
    {
        abort_unless($this->actor()->can('results.view'), 403);
        $children = $this->accessibleStudents();

        if ($children->isNotEmpty() && ($this->student_id === '' || ! $children->contains('id', (int) $this->student_id))) {
            $this->student_id = (string) $children->first()->id;
        }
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

    public function render(): View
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

        return view('livewire.exams.my-results', [
            'students' => $students,
            'selected' => $selected,
            'results' => $results,
            'snapshots' => $snapshots,
            'tickets' => $tickets,
        ])->title('My Results & Hall Tickets');
    }
}
