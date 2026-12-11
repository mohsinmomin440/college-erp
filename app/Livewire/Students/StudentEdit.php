<?php

declare(strict_types=1);

namespace App\Livewire\Students;

use App\Exceptions\Domain\DomainException;
use App\Models\Student;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class StudentEdit extends Component
{
    #[Locked]
    public int $studentId;

    public StudentEditForm $form;

    public function mount(Student $student): void
    {
        $this->authorize('update', $student);
        $this->studentId = $student->id;
        $this->form->fillFrom($student->load('user'));
    }

    public function save(): void
    {
        $student = Student::query()->with('user')->findOrFail($this->studentId);
        $this->authorize('update', $student);

        try {
            $this->form->for($student)->submit();
        } catch (DomainException $e) {
            Toast::error($e->getMessage(), $this);

            return;
        }

        $this->redirectRoute('students.show', ['student' => $student->id], navigate: true);
    }

    public function render(): View
    {
        return view('livewire.students.edit', StudentCreate::formOptions())->title('Edit student');
    }
}
