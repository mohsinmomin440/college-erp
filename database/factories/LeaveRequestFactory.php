<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Models\LeaveRequest;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LeaveRequest>
 */
class LeaveRequestFactory extends Factory
{
    public function definition(): array
    {
        return [
            'student_id' => Student::factory(),
            'from_date' => now()->toDateString(),
            'to_date' => now()->addDay()->toDateString(),
            'type' => LeaveType::Medical,
            'reason' => 'Fever',
            'status' => LeaveStatus::Pending,
        ];
    }
}
