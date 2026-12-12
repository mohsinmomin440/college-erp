<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\CgpaSnapshot;
use App\Models\Exam;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CgpaSnapshot>
 */
class CgpaSnapshotFactory extends Factory
{
    public function definition(): array
    {
        return [
            'student_id' => Student::factory(),
            'exam_id' => Exam::factory(),
            'semester_id' => fn (array $a) => Exam::query()->whereKey($a['exam_id'])->value('semester_id'),
            'cgpa' => '8.50',
            'total_credits' => 18,
            'earned_credits' => 18,
        ];
    }
}
