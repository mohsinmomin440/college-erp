<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Assignment;
use App\Models\SubjectAllocation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Assignment>
 */
class AssignmentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'subject_allocation_id' => SubjectAllocation::factory(),
            'title' => fake()->sentence(4),
            'description' => fake()->paragraph(),
            'due_at' => now()->addDays(7),
            'max_marks' => 20,
            'attachment_upload_id' => null,
            'allow_late' => false,
            'created_by' => fn (array $a) => SubjectAllocation::query()->with('faculty')->findOrFail($a['subject_allocation_id'])->faculty->user_id,
        ];
    }

    public function pastDue(): static
    {
        return $this->state(fn (): array => ['due_at' => now()->subDays(2)]);
    }

    public function allowLate(): static
    {
        return $this->state(fn (): array => ['allow_late' => true]);
    }
}
