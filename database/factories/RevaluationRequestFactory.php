<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\RevaluationStatus;
use App\Models\Exam;
use App\Models\Result;
use App\Models\RevaluationRequest;
use App\Models\Student;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RevaluationRequest>
 */
class RevaluationRequestFactory extends Factory
{
    public function definition(): array
    {
        return [
            'student_id' => Student::factory(),
            'exam_id' => Exam::factory(),
            'subject_id' => Subject::factory(),
            'result_id' => Result::factory(),
            'fee_payment_id' => null,
            'reason' => 'Requesting answer script re-evaluation',
            'status' => RevaluationStatus::Requested,
            'decided_by' => null,
            'decided_at' => null,
            'remarks' => null,
            'old_external' => '35.00',
            'new_external' => null,
        ];
    }
}
