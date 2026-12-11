<?php

declare(strict_types=1);

namespace App\Livewire\Students;

use App\DTOs\GuardianData;
use App\DTOs\StudentData;
use App\Livewire\Base\BaseForm;
use App\Models\Division;
use App\Models\Student;
use App\Services\Students\StudentProvisioningService;
use App\Support\Validation\StudentRules;
use Illuminate\Validation\Rule;

/** Add a student directly (without an admission application). */
final class StudentForm extends BaseForm
{
    public string $division_id = '';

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

    public string $guardian_name = '';

    public string $guardian_relation = '';

    public string $guardian_phone = '';

    public string $guardian_email = '';

    public string $guardian_occupation = '';

    public function rules(): array
    {
        return [
            'division_id' => ['required', 'integer', Rule::exists('divisions', 'id')->where('is_active', true)],
            ...StudentRules::personal(),
            ...StudentRules::guardian(),
        ];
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
        return app(StudentProvisioningService::class)->provision(
            StudentData::fromArray($validated),
            GuardianData::fromArray($validated),
            Division::query()->findOrFail((int) $validated['division_id']),
        );
    }

    protected function successMessage(): string
    {
        return 'Student added.';
    }
}
