<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Enums\Gender;
use App\Enums\StudentCategory;
use App\Models\Admission;
use App\Support\Phone;

/** Personal details of a student (from an admission, the create form or an import row). */
final readonly class StudentData
{
    public function __construct(
        public string $name,
        public ?string $email,
        public ?string $phone,
        public string $dob,
        public Gender $gender,
        public StudentCategory $category,
        public ?string $bloodGroup,
        public string $addressLine,
        public string $city,
        public string $state,
        public string $pincode,
    ) {}

    /**
     * @param  array<string, mixed>  $data  validated input
     */
    public static function fromArray(array $data): self
    {
        $optional = fn (string $key): ?string => isset($data[$key]) && $data[$key] !== '' ? trim((string) $data[$key]) : null;

        return new self(
            name: trim((string) $data['name']),
            email: ($email = $optional('email')) === null ? null : mb_strtolower($email),
            phone: Phone::normalize($optional('phone')),
            dob: (string) $data['dob'],
            gender: $data['gender'] instanceof Gender ? $data['gender'] : Gender::from((string) $data['gender']),
            category: $data['category'] instanceof StudentCategory ? $data['category'] : StudentCategory::from((string) $data['category']),
            bloodGroup: $optional('blood_group'),
            addressLine: trim((string) $data['address_line']),
            city: trim((string) $data['city']),
            state: trim((string) $data['state']),
            pincode: trim((string) $data['pincode']),
        );
    }

    public static function fromAdmission(Admission $a): self
    {
        return new self(
            $a->name, mb_strtolower($a->email), Phone::normalize($a->phone), $a->dob->toDateString(), $a->gender, $a->category,
            $a->blood_group, $a->address_line, $a->city, $a->state, $a->pincode,
        );
    }

    /** @return array<string, mixed> columns of `students` */
    public function studentAttributes(): array
    {
        return [
            'phone' => $this->phone,
            'dob' => $this->dob,
            'gender' => $this->gender,
            'category' => $this->category,
            'blood_group' => $this->bloodGroup,
            'address_line' => $this->addressLine,
            'city' => $this->city,
            'state' => $this->state,
            'pincode' => $this->pincode,
        ];
    }
}
