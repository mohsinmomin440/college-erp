<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AcademicYear;
use App\Models\Division;
use App\Models\Semester;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Division>
 */
class DivisionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'semester_id' => Semester::factory(),
            'course_id' => fn (array $attributes) => Semester::query()->whereKey($attributes['semester_id'])->value('course_id'),
            'academic_year_id' => AcademicYear::factory(),
            'name' => Str::upper(Str::random(3)),
            'capacity' => 60,
            'is_active' => true,
        ];
    }
}
