<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\SubjectType;
use App\Models\Semester;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Subject>
 */
class SubjectFactory extends Factory
{
    public function definition(): array
    {
        return [
            'semester_id' => Semester::factory(),
            'course_id' => fn (array $attributes) => Semester::query()->whereKey($attributes['semester_id'])->value('course_id'),
            'code' => 'S-'.Str::upper(Str::random(6)),
            'name' => Str::title(fake()->words(2, true)),
            'type' => SubjectType::Theory,
            'credits' => 4,
            'internal_max' => 30,
            'external_max' => 70,
            'internal_pass' => 12,
            'external_pass' => 28,
            'total_pass' => 40,
            'is_active' => true,
        ];
    }
}
