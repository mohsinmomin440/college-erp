<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Course;
use App\Models\Semester;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Semester>
 */
class SemesterFactory extends Factory
{
    public function definition(): array
    {
        return [
            'course_id' => Course::factory(),
            'number' => 1,
            'name' => 'Semester 1',
            'is_active' => true,
        ];
    }
}
