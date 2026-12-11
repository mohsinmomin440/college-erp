<?php

declare(strict_types=1);

namespace App\Livewire\Admissions;

use App\Actions\Students\SubmitAdmissionAction;
use App\DTOs\GuardianData;
use App\DTOs\StudentData;
use App\Enums\DocumentType;
use App\Enums\Gender;
use App\Enums\GuardianRelation;
use App\Enums\StudentCategory;
use App\Exceptions\Domain\DomainException;
use App\Models\AcademicYear;
use App\Models\Course;
use App\Support\Validation\StudentRules;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Public admission form (Module 5). Guarded by a per-IP rate limit and a
 * honeypot field; a captcha can be added to rules() later ("captcha-ready").
 */
final class ApplyForm extends Component
{
    use WithFileUploads;

    public const MAX_PER_HOUR = 5;

    public string $course_id = '';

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

    public string $previous_school = '';

    public string $previous_marks = '';

    public string $guardian_name = '';

    public string $guardian_relation = '';

    public string $guardian_phone = '';

    public string $guardian_email = '';

    public string $guardian_occupation = '';

    /** @var array<string, UploadedFile|null> DocumentType value => file */
    public array $documents = [];

    /** Honeypot: hidden from people, filled by bots. */
    public string $website = '';

    public ?string $applicationNo = null;

    public function submit(SubmitAdmissionAction $submit): void
    {
        $key = 'admission-apply:'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, self::MAX_PER_HOUR)) {
            throw ValidationException::withMessages(['form' => 'Too many applications from this connection. Try again in an hour.']);
        }

        $validated = $this->validate($this->rules(), StudentRules::messages(), StudentRules::attributes());
        RateLimiter::hit($key, 3600);

        if ($this->website !== '') {
            $this->applicationNo = 'APP-RECEIVED'; // pretend success for bots, store nothing

            return;
        }

        try {
            $admission = $submit->execute(
                Course::query()->findOrFail((int) $validated['course_id']),
                StudentData::fromArray($validated),
                GuardianData::fromArray($validated),
                $validated['previous_school'] !== '' ? $validated['previous_school'] : null,
                (string) $validated['previous_marks'],
                array_filter($this->documents, fn ($file) => $file instanceof UploadedFile),
                request()->ip(),
            );
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['form' => $e->getMessage()]);
        }

        $this->applicationNo = $admission->application_no;
        $this->reset('documents');
    }

    /** @return array<string, mixed> */
    protected function rules(): array
    {
        $rules = [
            'course_id' => ['required', 'integer', Rule::exists('courses', 'id')->where('is_active', true)],
            ...StudentRules::personal(emailRequired: true, phoneRequired: true),
            ...StudentRules::guardian(),
            'previous_school' => ['nullable', 'string', 'max:150'],
            'previous_marks' => ['required', 'numeric', 'decimal:0,2', 'between:0,100'],
            'website' => ['nullable', 'string'],
        ];

        foreach (DocumentType::cases() as $type) {
            $rules['documents.'.$type->value] = [$type->isRequired() ? 'required' : 'nullable', 'file', 'max:2048', 'mimes:'.implode(',', $type->extensions())];
        }

        return $rules;
    }

    public function render(): View
    {
        $year = AcademicYear::current();

        return view('livewire.admissions.apply', [
            'year' => $year?->is_active ? $year : null,
            'courses' => Course::options(activeOnly: true),
            'genders' => Gender::options(),
            'categories' => StudentCategory::options(),
            'relations' => GuardianRelation::options(),
            'bloodGroups' => array_combine(StudentRules::BLOOD_GROUPS, StudentRules::BLOOD_GROUPS),
            'documentTypes' => DocumentType::cases(),
        ])->layout('layouts::guest', ['title' => 'Apply for admission', 'wide' => true]);
    }
}
