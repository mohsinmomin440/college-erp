<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Course;
use App\Models\Department;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * A course without semesters (CourseService creates them); use withSemesters().
 *
 * @extends Factory<Course>
 */
class CourseFactory extends Factory
{
    public function definition(): array
    {
        return [
            'department_id' => Department::factory(),
            'name' => 'Bachelor of '.Str::title(fake()->unique()->word()),
            'code' => 'C'.Str::upper(Str::random(5)),
            'duration_years' => 3,
            'total_semesters' => 6,
            'credits_required' => 120,
            'is_active' => true,
        ];
    }

    public function withSemesters(): static
    {
        return $this->afterCreating(function (Course $course): void {
            for ($n = 1; $n <= $course->total_semesters; $n++) {
                $course->semesters()->create(['number' => $n, 'name' => 'Semester '.$n]);
            }
        });
    }
}
