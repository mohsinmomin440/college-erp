<?php

declare(strict_types=1);

namespace App\Livewire\Students;

use App\Enums\EnrollmentStatus;
use App\Enums\ResultStatus;
use App\Enums\StudentStatus;
use App\Enums\UserStatus;
use App\Exceptions\Domain\DomainException;
use App\Models\Division;
use App\Models\Result;
use App\Models\Student;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Students\StudentService;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Student profile: personal, academics (enrollment history), guardians; admin actions. */
final class StudentShow extends Component
{
    #[Locked]
    public int $studentId;

    public string $division_id = '';

    public function mount(Student $student): void
    {
        $this->authorize('view', $student);
        $this->studentId = $student->id;
        $this->division_id = (string) $student->division_id;
    }

    public function moveDivision(StudentService $students): void
    {
        $student = $this->student();
        $this->authorize('update', $student);
        $this->validate(['division_id' => ['required', 'integer', Rule::exists('divisions', 'id')]]);

        $this->run(fn () => $students->moveToDivision($student, Division::query()->findOrFail((int) $this->division_id)), __('Division changed.'));
    }

    public function changeStatus(string $status, StudentService $students): void
    {
        $student = $this->student();
        $this->authorize('update', $student);
        $target = StudentStatus::tryFrom($status);
        abort_if($target === null, 404);

        $this->run(fn () => $students->changeStatus($student, $target, $this->actor()), $target === StudentStatus::Dropped ? __('Student marked as dropped; the account is deactivated.') : __('Student re-admitted.'));
    }

    public function resendInvite(AccountService $accounts): void
    {
        $student = $this->student();
        $this->authorize('update', $student);

        $this->run(fn () => $accounts->resendInvite($student->user, $this->actor()), __('Invitation sent again.'));
    }

    private function run(callable $action, string $success): void
    {
        try {
            $action();
            Toast::success($success, $this);
        } catch (DomainException $e) {
            Toast::error($e->getMessage(), $this);
        }
    }

    private function student(): Student
    {
        return Student::query()->with([
            'user', 'course.department', 'currentSemester', 'division.course', 'division.semester', 'academicYear', 'admission', 'photo',
            'guardians.user', 'batches', 'enrollments' => fn ($q) => $q->with(['academicYear', 'semester', 'division'])->orderByDesc('id'),
        ])->findOrFail($this->studentId);
    }

    private function actor(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }

    public function render(): View
    {
        $student = $this->student();
        $active = $student->enrollments->firstWhere('status', EnrollmentStatus::Active);
        $publishedResults = $this->actor()->can('results.view')
            ? Result::query()
                ->visibleTo($this->actor())
                ->where('student_id', $student->id)
                ->whereNotNull('published_at')
                ->where('result_status', '!=', ResultStatus::Withheld->value)
                ->with(['exam:id,name,type', 'semester:id,name'])
                ->orderByDesc('published_at')
                ->get()
            : collect();

        return view('livewire.students.show', [
            'student' => $student,
            'divisions' => $active === null ? [] : Division::query()->with(['course:id,code', 'semester:id,number'])
                ->where('semester_id', $active->semester_id)->where('academic_year_id', $active->academic_year_id)->where('is_active', true)
                ->orderBy('name')->get()->mapWithKeys(fn (Division $d): array => [$d->id => $d->label()])->all(),
            'invited' => $student->user->status === UserStatus::Invited,
            'publishedResults' => $publishedResults,
        ])->title($student->user->name);
    }
}
