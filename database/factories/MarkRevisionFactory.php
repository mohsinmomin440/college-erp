<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Mark;
use App\Models\MarkRevision;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MarkRevision>
 */
class MarkRevisionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'mark_id' => Mark::factory(),
            'old_values' => ['external_marks' => '50.00'],
            'new_values' => ['external_marks' => '55.00'],
            'reason' => 'Rechecking correction',
            'changed_by' => User::factory(),
        ];
    }
}
