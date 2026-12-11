<?php

declare(strict_types=1);

namespace App\Imports;

use App\DTOs\GuardianData;
use App\DTOs\StudentData;
use App\Models\Division;
use App\Services\Students\StudentProvisioningService;
use App\Support\AcademicContext;
use App\Support\ImportDate;
use App\Support\Validation\StudentRules;
use Illuminate\Validation\Rule;

/**
 * Student Excel/CSV import into divisions of the current academic year.
 * Each row goes through StudentProvisioningService (seat check, enrollment
 * number, accounts, parent link), so capacity errors appear on the row.
 */
final class StudentImport extends BaseImport
{
    public const HEADINGS = [
        'name', 'email', 'phone', 'dob', 'gender', 'category', 'blood_group', 'address_line', 'city', 'state', 'pincode',
        'course_code', 'semester', 'division',
        'guardian_name', 'guardian_relation', 'guardian_phone', 'guardian_email', 'guardian_occupation',
    ];

    /** @var array<string, int>|null "course|semester|division" (lower case) => division id */
    private ?array $divisions = null;

    public function __construct(
        private readonly StudentProvisioningService $provisioning,
        private readonly AcademicContext $context,
    ) {}

    public function headings(): array
    {
        return self::HEADINGS;
    }

    public function rules(): array
    {
        $rules = [
            ...StudentRules::personal(),
            ...StudentRules::guardian(),
            'division_id' => ['required', 'integer'],
        ];
        $rules['email'][] = Rule::unique('users', 'email');

        return $rules;
    }

    public function messages(): array
    {
        return StudentRules::messages() + [
            'division_id.integer' => 'No active division matches course_code + semester + division in the current year.',
            'division_id.required' => 'Give course_code, semester and division.',
            'email.unique' => 'This email already belongs to an account.',
        ];
    }

    public function attributes(): array
    {
        return StudentRules::attributes();
    }

    public function prepare(array $row): array
    {
        $row = parent::prepare($row);

        foreach (['gender', 'category', 'guardian_relation', 'email', 'guardian_email'] as $key) {
            $row[$key] = mb_strtolower((string) ($row[$key] ?? ''));
        }

        foreach (['phone', 'guardian_phone', 'pincode'] as $key) {
            $row[$key] = isset($row[$key]) && $row[$key] !== '' ? (string) $row[$key] : null;
        }

        $row['blood_group'] = mb_strtoupper((string) ($row['blood_group'] ?? ''));
        $row['dob'] = ImportDate::normalize($row['dob'] ?? null);

        $key = mb_strtolower(trim((string) ($row['course_code'] ?? '')).'|'.trim((string) ($row['semester'] ?? '')).'|'.trim((string) ($row['division'] ?? '')));
        $row['division_id'] = $key === '||' ? null : ($this->divisionIds()[$key] ?? 'unknown');

        return array_map(fn (mixed $v): mixed => $v === '' ? null : $v, $row);
    }

    public function uniqueInFile(): array
    {
        return ['email'];
    }

    public function persist(array $row): void
    {
        $this->provisioning->provision(
            StudentData::fromArray($row),
            GuardianData::fromArray($row),
            Division::query()->findOrFail((int) $row['division_id']),
        );
    }

    /** @return array<string, int> */
    private function divisionIds(): array
    {
        return $this->divisions ??= Division::query()
            ->with(['course:id,code', 'semester:id,number'])
            ->where('academic_year_id', $this->context->yearId())->where('is_active', true)
            ->get()
            ->mapWithKeys(fn (Division $d): array => [mb_strtolower($d->course->code.'|'.$d->semester->number.'|'.$d->name) => $d->id])
            ->all();
    }
}
