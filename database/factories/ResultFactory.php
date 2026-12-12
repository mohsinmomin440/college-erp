<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ResultStatus;
use App\Models\Exam;
use App\Models\Result;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Result>
 */
class ResultFactory extends Factory
{
    public function definition(): array
    {
        return [
            'student_id' => Student::factory(),
            'exam_id' => Exam::factory(),
            'semester_id' => fn (array $a) => Exam::query()->whereKey($a['exam_id'])->value('semester_id'),
            'total_marks' => '80.00',
            'max_marks' => 100,
            'percentage' => '80.00',
            'sgpa' => '9.00',
            'result_status' => ResultStatus::Pass,
            'backlog_count' => 0,
            'computed_at' => now(),
            'published_at' => null,
            'revised_at' => null,
            'withheld_reason' => null,
            'verification_id' => (string) Str::ulid(),
        ];
    }
}
