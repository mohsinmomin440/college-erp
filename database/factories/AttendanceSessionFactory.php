<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\SessionStatus;
use App\Models\AttendanceSession;
use App\Models\Period;
use App\Models\SubjectAllocation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A session of an allocation, marked by its faculty. Bypasses AttendanceService.
 *
 * @extends Factory<AttendanceSession>
 */
class AttendanceSessionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'subject_allocation_id' => SubjectAllocation::factory(),
            'division_id' => fn (array $a) => SubjectAllocation::query()->whereKey($a['subject_allocation_id'])->value('division_id'),
            'batch_id' => fn (array $a) => SubjectAllocation::query()->whereKey($a['subject_allocation_id'])->value('batch_id'),
            'marked_by' => fn (array $a) => SubjectAllocation::query()->whereKey($a['subject_allocation_id'])->value('faculty_id'),
            'date' => now()->toDateString(),
            'period_id' => Period::factory(),
            'status' => SessionStatus::Open,
            'is_extra' => false,
        ];
    }
}
