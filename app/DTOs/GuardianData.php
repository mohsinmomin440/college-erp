<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Enums\GuardianRelation;
use App\Models\Admission;
use App\Support\Phone;

final readonly class GuardianData
{
    public function __construct(
        public string $name,
        public GuardianRelation $relation,
        public string $phone,
        public ?string $email,
        public ?string $occupation,
    ) {}

    /**
     * @param  array<string, mixed>  $data  keys guardian_name, guardian_relation, guardian_phone, guardian_email, guardian_occupation
     */
    public static function fromArray(array $data): self
    {
        $email = trim((string) ($data['guardian_email'] ?? ''));
        $occupation = trim((string) ($data['guardian_occupation'] ?? ''));
        $relation = $data['guardian_relation'];

        return new self(
            name: trim((string) $data['guardian_name']),
            relation: $relation instanceof GuardianRelation ? $relation : GuardianRelation::from((string) $relation),
            phone: (string) Phone::normalize((string) $data['guardian_phone']),
            email: $email === '' ? null : mb_strtolower($email),
            occupation: $occupation === '' ? null : $occupation,
        );
    }

    public static function fromAdmission(Admission $a): self
    {
        return new self($a->guardian_name, $a->guardian_relation, (string) Phone::normalize($a->guardian_phone), $a->guardian_email, $a->guardian_occupation);
    }
}
