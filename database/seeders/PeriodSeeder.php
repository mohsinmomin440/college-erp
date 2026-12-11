<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Period;
use Illuminate\Database\Seeder;

/**
 * Sample college day (non-production; real timings are entered by the Admin):
 * six one-hour lectures from 08:00 with a 30-minute break after the third.
 */
class PeriodSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction() || Period::query()->exists()) {
            return;
        }

        $slots = [
            ['Lecture 1', '08:00', '09:00', false], ['Lecture 2', '09:00', '10:00', false], ['Lecture 3', '10:00', '11:00', false],
            ['Break', '11:00', '11:30', true],
            ['Lecture 4', '11:30', '12:30', false], ['Lecture 5', '12:30', '13:30', false], ['Lecture 6', '13:30', '14:30', false],
        ];

        foreach ($slots as [$name, $start, $end, $isBreak]) {
            Period::query()->create(['name' => $name, 'start_time' => $start, 'end_time' => $end, 'is_break' => $isBreak]);
        }
    }
}
