<?php

declare(strict_types=1);

namespace App\Imports;

use App\DTOs\StaffData;
use App\Models\Department;
use App\Models\User;
use App\Services\Accounts\UserProvisioningService;
use App\Support\Validation\StaffRules;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

/**
 * Staff Excel/CSV import. Columns: name, email, phone, type, department_code,
 * designation, qualification, experience_years, joining_date.
 */
final class StaffImport extends BaseImport
{
    /** @var array<string, int>|null lower-case code => id */
    private ?array $departments = null;

    public function __construct(
        private readonly User $actor,
        private readonly StaffRules $staffRules,
        private readonly UserProvisioningService $provisioning,
    ) {}

    public const HEADINGS = ['name', 'email', 'phone', 'type', 'department_code', 'designation', 'qualification', 'experience_years', 'joining_date'];

    public function headings(): array
    {
        return self::HEADINGS;
    }

    public function rules(): array
    {
        return $this->staffRules->create($this->actor) + [
            'department_code' => ['nullable', 'string'],
        ];
    }

    public function messages(): array
    {
        return StaffRules::messages() + [
            'department_id.exists' => 'Unknown department code.',
            'department_id.integer' => 'Unknown department code.',
        ];
    }

    public function prepare(array $row): array
    {
        $row = parent::prepare($row);
        $row['type'] = mb_strtolower((string) ($row['type'] ?? ''));
        $row['email'] = mb_strtolower((string) ($row['email'] ?? ''));
        $row['phone'] = isset($row['phone']) && $row['phone'] !== '' ? (string) $row['phone'] : null;

        $code = mb_strtolower(trim((string) ($row['department_code'] ?? '')));
        $row['department_id'] = $code === '' ? null : ($this->departmentIds()[$code] ?? 'unknown:'.$code);

        $row['joining_date'] = $this->parseDate($row['joining_date'] ?? null);

        return $row;
    }

    public function uniqueInFile(): array
    {
        return ['email', 'phone'];
    }

    public function persist(array $row): void
    {
        $this->provisioning->createStaff(StaffData::fromArray($row));
    }

    /** @return array<string, int> */
    private function departmentIds(): array
    {
        return $this->departments ??= Department::query()->where('is_active', true)->pluck('id', 'code')
            ->mapWithKeys(fn (int $id, string $code): array => [mb_strtolower($code) => $id])
            ->all();
    }

    private function parseDate(mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            if (is_numeric($value)) {
                return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $value))->toDateString();
            }

            foreach (['d-m-Y', 'd/m/Y', 'Y-m-d'] as $format) {
                $date = Carbon::createFromFormat('!'.$format, (string) $value);

                if ($date !== null && $date->format($format) === (string) $value) {
                    return $date->toDateString();
                }
            }
        } catch (Throwable) {
            // fall through: let validation report the bad date
        }

        return $value;
    }
}
