<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Division;
use App\Models\Faculty;
use App\Models\Subject;
use App\Models\SubjectAllocation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Keeps the subject, division and year consistent: give a division (or let it
 * be made) and the subject is created in the division's course + semester.
 *
 * @extends Factory<SubjectAllocation>
 */
class SubjectAllocationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'division_id' => Division::factory(),
            'academic_year_id' => fn (array $a) => Division::query()->whereKey($a['division_id'])->value('academic_year_id'),
            'subject_id' => fn (array $a) => Subject::factory()->create([
                'semester_id' => Division::query()->whereKey($a['division_id'])->value('semester_id'),
            ])->id,
            'batch_id' => null,
            'faculty_id' => Faculty::factory(),
        ];
    }
}
