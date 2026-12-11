<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\Gender;
use App\Enums\RoleName;
use App\Enums\StudentCategory;
use App\Enums\StudentStatus;
use App\Models\Division;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * A student in a division (course, semester and year follow the division).
 * Bypasses StudentProvisioningService: no seat check, no enrollment row —
 * use the service in tests that need those.
 *
 * @extends Factory<Student>
 */
class StudentFactory extends Factory
{
    public function definition(): array
    {
        $enrollment = 'T'.Str::upper(Str::random(9));

        return [
            'user_id' => fn () => User::factory()->role(RoleName::Student)->create(['login_id' => $enrollment]),
            'enrollment_no' => $enrollment,
            'division_id' => Division::factory(),
            'course_id' => fn (array $a) => Division::query()->whereKey($a['division_id'])->value('course_id'),
            'current_semester_id' => fn (array $a) => Division::query()->whereKey($a['division_id'])->value('semester_id'),
            'academic_year_id' => fn (array $a) => Division::query()->whereKey($a['division_id'])->value('academic_year_id'),
            'phone' => null,
            'dob' => '2006-05-14',
            'gender' => Gender::Female,
            'category' => StudentCategory::General,
            'blood_group' => 'B+',
            'address_line' => '12, Station Road',
            'city' => 'Surat',
            'state' => 'Gujarat',
            'pincode' => '395003',
            'status' => StudentStatus::Active,
        ];
    }
}
