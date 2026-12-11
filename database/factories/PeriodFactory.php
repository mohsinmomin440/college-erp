<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Period;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Consecutive one-hour periods from 07:00 so factories never overlap.
 *
 * @extends Factory<Period>
 */
class PeriodFactory extends Factory
{
    private static int $hour = 6;

    public function definition(): array
    {
        $hour = self::$hour = self::$hour >= 22 ? 7 : self::$hour + 1;

        return [
            'name' => 'Period '.fake()->unique()->numberBetween(1, 100000),
            'start_time' => sprintf('%02d:00:00', $hour),
            'end_time' => sprintf('%02d:00:00', $hour + 1),
            'is_break' => false,
            'is_active' => true,
        ];
    }
}
