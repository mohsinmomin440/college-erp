<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\GradeScale;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Give min/max explicitly in tests; the default is the top band.
 *
 * @extends Factory<GradeScale>
 */
class GradeScaleFactory extends Factory
{
    public function definition(): array
    {
        return [
            'min_percent' => '90.00',
            'max_percent' => '100.00',
            'grade' => 'O',
            'grade_point' => '10.00',
            'is_pass' => true,
        ];
    }
}
