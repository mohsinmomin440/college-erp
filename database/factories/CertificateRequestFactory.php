<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CertificateStatus;
use App\Enums\CertificateType;
use App\Models\CertificateRequest;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<CertificateRequest>
 */
class CertificateRequestFactory extends Factory
{
    public function definition(): array
    {
        return [
            'student_id' => Student::factory(),
            'type' => CertificateType::Bonafide,
            'purpose' => 'Scholarship application',
            'status' => CertificateStatus::Requested,
            'requested_by' => User::factory(),
            'decided_by' => null,
            'decided_at' => null,
            'remarks' => null,
            'certificate_no' => null,
            'copy_no' => 1,
            'issued_at' => null,
            'pdf_upload_id' => null,
            'result_id' => null,
            'leaving_date' => null,
            'verification_id' => (string) Str::ulid(),
        ];
    }
}
