<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ExamStatus;
use App\Enums\ExamType;
use App\Models\AcademicYear;
use App\Models\Exam;
use App\Models\Semester;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Exam>
 */
class ExamFactory extends Factory
{
    public function definition(): array
    {
        return [
            'academic_year_id' => AcademicYear::factory(),
            'semester_id' => Semester::factory(),
            'name' => 'End Semester Exam '.fake()->unique()->numberBetween(1, 999),
            'type' => ExamType::External,
            'start_date' => '2026-11-10',
            'end_date' => '2026-11-25',
            'status' => ExamStatus::Draft,
            'created_by' => null,
        ];
    }
}
