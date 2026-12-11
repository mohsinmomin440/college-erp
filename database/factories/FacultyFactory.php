<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\EmploymentStatus;
use App\Enums\RoleName;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Creates a faculty profile + its user with the `faculty` role.
 *
 * @extends Factory<Faculty>
 */
class FacultyFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->role(RoleName::Faculty),
            'employee_code' => 'EMP-T-'.Str::upper(Str::random(8)),
            'department_id' => Department::factory(),
            'designation' => 'Assistant Professor',
            'qualification' => 'M.Sc.',
            'experience_years' => 3,
            'joining_date' => now()->subYears(3)->toDateString(),
            'status' => EmploymentStatus::Active,
        ];
    }
}
