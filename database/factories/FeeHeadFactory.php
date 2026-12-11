<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\FeeHead;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<FeeHead> */
final class FeeHeadFactory extends Factory
{
    protected $model = FeeHead::class;

    public function definition(): array
    {
        return ['name' => fake()->unique()->words(2, true).' fee', 'is_refundable' => false, 'is_active' => true];
    }
}
