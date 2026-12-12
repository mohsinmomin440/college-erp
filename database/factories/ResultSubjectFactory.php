<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Result;
use App\Models\ResultSubject;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ResultSubject>
 */
class ResultSubjectFactory extends Factory
{
    public function definition(): array
    {
        return [
            'result_id' => Result::factory(),
            'subject_id' => Subject::factory(),
            'internal' => '25.00',
            'external' => '55.00',
            'total' => '80.00',
            'max_total' => 100,
            'grade' => 'A+',
            'grade_point' => '9.00',
            'credits' => 4,
            'credits_earned' => 4,
            'is_pass' => true,
            'is_absent' => false,
            'attempt_no' => 1,
        ];
    }
}
