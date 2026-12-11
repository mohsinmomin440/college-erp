<?php

declare(strict_types=1);

namespace App\Support\Validation;

use App\Enums\Gender;
use App\Enums\GuardianRelation;
use App\Enums\StudentCategory;
use App\Support\Phone;
use Illuminate\Validation\Rule;

/**
 * Student and guardian validation shared by the public admission form, the
 * create/edit forms and the Excel import.
 */
final class StudentRules
{
    public const BLOOD_GROUPS = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];

    /**
     * @return array<string, mixed>
     */
    public static function personal(bool $emailRequired = false, bool $phoneRequired = false): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'email' => [$emailRequired ? 'required' : 'nullable', 'email:rfc', 'max:150'],
            'phone' => [$phoneRequired ? 'required' : 'nullable', 'string', Phone::RULE],
            'dob' => ['required', 'date', 'before:-14 years', 'after:-80 years'],
            'gender' => ['required', Rule::enum(Gender::class)],
            'category' => ['required', Rule::enum(StudentCategory::class)],
            'blood_group' => ['nullable', Rule::in(self::BLOOD_GROUPS)],
            'address_line' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:100'],
            'state' => ['required', 'string', 'max:100'],
            'pincode' => ['required', 'string', 'regex:/^[1-9][0-9]{5}$/'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function guardian(): array
    {
        return [
            'guardian_name' => ['required', 'string', 'max:100'],
            'guardian_relation' => ['required', Rule::enum(GuardianRelation::class)],
            'guardian_phone' => ['required', 'string', Phone::RULE],
            'guardian_email' => ['nullable', 'email:rfc', 'max:150'],
            'guardian_occupation' => ['nullable', 'string', 'max:100'],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'phone.regex' => 'Enter a valid phone number (10–15 digits).',
            'guardian_phone.regex' => 'Enter a valid phone number (10–15 digits).',
            'pincode.regex' => 'Enter a valid 6-digit PIN code.',
            'dob.before' => 'The student must be at least 14 years old.',
            'dob.after' => 'Enter a valid date of birth.',
        ];
    }

    /** @return array<string, string> */
    public static function attributes(): array
    {
        return [
            'dob' => 'date of birth', 'address_line' => 'address', 'guardian_name' => 'guardian name',
            'guardian_relation' => 'relation', 'guardian_phone' => 'guardian phone', 'guardian_email' => 'guardian email',
            'guardian_occupation' => 'occupation', 'previous_marks' => 'previous marks (%)',
        ];
    }
}
