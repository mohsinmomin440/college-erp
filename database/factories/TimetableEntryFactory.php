<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\Weekday;
use App\Models\Period;
use App\Models\SubjectAllocation;
use App\Models\TimetableEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A lecture slot; year, division, batch and faculty follow the allocation.
 * Bypasses TimetableService (no conflict checks) — tests of the rules use the service.
 *
 * @extends Factory<TimetableEntry>
 */
class TimetableEntryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'subject_allocation_id' => SubjectAllocation::factory(),
            'academic_year_id' => fn (array $a) => SubjectAllocation::query()->whereKey($a['subject_allocation_id'])->value('academic_year_id'),
            'division_id' => fn (array $a) => SubjectAllocation::query()->whereKey($a['subject_allocation_id'])->value('division_id'),
            'semester_id' => fn (array $a) => SubjectAllocation::query()->whereKey($a['subject_allocation_id'])->firstOrFail()->division()->value('semester_id'),
            'batch_id' => fn (array $a) => SubjectAllocation::query()->whereKey($a['subject_allocation_id'])->value('batch_id'),
            'faculty_id' => fn (array $a) => SubjectAllocation::query()->whereKey($a['subject_allocation_id'])->value('faculty_id'),
            'day_of_week' => Weekday::Monday,
            'period_id' => Period::factory(),
            'room_id' => null,
            'effective_from' => fn (array $a) => SubjectAllocation::query()->whereKey($a['subject_allocation_id'])->firstOrFail()->academicYear()->value('start_date'),
            'effective_to' => null,
        ];
    }
}
