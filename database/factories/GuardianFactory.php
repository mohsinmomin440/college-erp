<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\GuardianRelation;
use App\Models\Guardian;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A guardian without a login (give user_id for one).
 *
 * @extends Factory<Guardian>
 */
class GuardianFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => null,
            'name' => fake()->name(),
            'relation' => GuardianRelation::Father,
            'phone' => '9'.fake()->unique()->numerify('#########'),
            'email' => null,
            'occupation' => 'Business',
        ];
    }
}
