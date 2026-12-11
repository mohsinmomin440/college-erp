<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\RoomType;
use App\Models\Room;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Room>
 */
class RoomFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Room '.fake()->unique()->numberBetween(100, 99999),
            'type' => RoomType::Classroom,
            'capacity' => 60,
            'is_active' => true,
        ];
    }
}
