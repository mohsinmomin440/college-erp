<?php

declare(strict_types=1);

namespace App\Livewire\Students;

use App\DTOs\StudentData;
use App\Livewire\Base\BaseForm;
use App\Models\Student;
use App\Services\Students\StudentService;
use App\Support\Validation\StudentRules;
use Illuminate\Validation\Rule;
use LogicException;

/** Edit a student's personal details (division and status have their own actions). */
final class StudentEditForm extends BaseForm
{
    public string $name = '';

    public string $email = '';

    public string $phone = '';

    public string $dob = '';

    public string $gender = '';

    public string $category = '';

    public string $blood_group = '';

    public string $address_line = '';

    public string $city = '';

    public string $state = '';

    public string $pincode = '';

    /** Set by the component on every request; never taken from the browser. */
    protected ?Student $student = null;

    public function fillFrom(Student $student): void
    {
        $this->student = $student;
        $this->name = $student->user->name;
        $this->email = (string) $student->user->email;
        $this->phone = (string) $student->phone;
        $this->dob = $student->dob->toDateString();
        $this->gender = $student->gender->value;
        $this->category = $student->category->value;
        $this->blood_group = (string) $student->blood_group;
        $this->address_line = $student->address_line;
        $this->city = $student->city;
        $this->state = $student->state;
        $this->pincode = $student->pincode;
    }

    public function for(Student $student): self
    {
        $this->student = $student;

        return $this;
    }

    public function rules(): array
    {
        $rules = StudentRules::personal();
        $rules['email'][] = Rule::unique('users', 'email')->ignore($this->student?->user_id);

        return $rules;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return StudentRules::messages();
    }

    /** @return array<string, string> */
    public function validationAttributes(): array
    {
        return StudentRules::attributes();
    }

    protected function handle(array $validated): Student
    {
        if ($this->student === null) {
            throw new LogicException('Call for($student) before submit().');
        }

        return app(StudentService::class)->update($this->student, StudentData::fromArray($validated));
    }

    protected function successMessage(): string
    {
        return 'Student details saved.';
    }
}
