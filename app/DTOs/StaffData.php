<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Enums\StaffType;
use Illuminate\Support\Carbon;

/** Input for creating/updating a staff account (roadmap 5.3-B). */
final readonly class StaffData
{
    public function __construct(
        public string $name,
        public string $email,
        public ?string $phone,
        public StaffType $type,
        public string $designation,
        public ?int $departmentId = null,
        public ?string $qualification = null,
        public ?int $experienceYears = null,
        public ?Carbon $joiningDate = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data  validated input
     */
    public static function fromArray(array $data): self
    {
        $blank = fn (string $key): ?string => isset($data[$key]) && trim((string) $data[$key]) !== '' ? trim((string) $data[$key]) : null;

        return new self(
            name: trim((string) $data['name']),
            email: mb_strtolower(trim((string) $data['email'])),
            phone: $blank('phone'),
            type: $data['type'] instanceof StaffType ? $data['type'] : StaffType::from((string) $data['type']),
            designation: trim((string) $data['designation']),
            departmentId: isset($data['department_id']) && $data['department_id'] !== '' ? (int) $data['department_id'] : null,
            qualification: $blank('qualification'),
            experienceYears: isset($data['experience_years']) && $data['experience_years'] !== '' ? (int) $data['experience_years'] : null,
            joiningDate: $blank('joining_date') !== null ? Carbon::parse((string) $data['joining_date']) : null,
        );
    }
}
