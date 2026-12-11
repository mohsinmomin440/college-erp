<?php

declare(strict_types=1);

namespace App\Livewire\Students;

use App\Enums\Gender;
use App\Enums\GuardianRelation;
use App\Enums\StudentCategory;
use App\Exceptions\Domain\DomainException;
use App\Models\Division;
use App\Models\Student;
use App\Support\AcademicContext;
use App\Support\Toast;
use App\Support\Validation\StudentRules;
use Illuminate\Contracts\View\View;
use Livewire\Component;

final class StudentCreate extends Component
{
    public StudentForm $form;

    public function mount(): void
    {
        $this->authorize('create', Student::class);
    }

    public function save(): void
    {
        $this->authorize('create', Student::class);

        try {
            /** @var Student $student */
            $student = $this->form->submit();
        } catch (DomainException $e) {
            Toast::error($e->getMessage(), $this);

            return;
        }

        Toast::success('Student added: '.$student->enrollment_no.'. An invitation is sent if an email was given.');
        $this->redirectRoute('students.show', ['student' => $student->id], navigate: true);
    }

    public function render(AcademicContext $context): View
    {
        return view('livewire.students.create', [
            'divisions' => Division::options($context->yearId(), activeOnly: true),
            ...self::formOptions(),
        ])->title('Add student');
    }

    /** @return array<string, array<string, string>> */
    public static function formOptions(): array
    {
        return [
            'genders' => Gender::options(),
            'categories' => StudentCategory::options(),
            'relations' => GuardianRelation::options(),
            'bloodGroups' => array_combine(StudentRules::BLOOD_GROUPS, StudentRules::BLOOD_GROUPS),
        ];
    }
}
