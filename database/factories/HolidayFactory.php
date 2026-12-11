<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\HolidayType;
use App\Models\AcademicYear;
use App\Models\Holiday;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Holiday>
 */
class HolidayFactory extends Factory
{
    public function definition(): array
    {
        return [
            'academic_year_id' => AcademicYear::factory(),
            'date' => fn (array $a) => AcademicYear::query()->whereKey($a['academic_year_id'])->value('start_date'),
            'title' => 'Holiday '.fake()->unique()->numberBetween(1, 100000),
            'type' => HolidayType::Public,
        ];
    }
}
