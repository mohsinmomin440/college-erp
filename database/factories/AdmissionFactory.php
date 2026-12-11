<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AdmissionStatus;
use App\Enums\Gender;
use App\Enums\GuardianRelation;
use App\Enums\StudentCategory;
use App\Models\AcademicYear;
use App\Models\Admission;
use App\Models\Course;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An application without documents (see tests for withDocuments helpers).
 *
 * @extends Factory<Admission>
 */
class AdmissionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'application_no' => 'APP-T-'.fake()->unique()->numerify('######'),
            'academic_year_id' => AcademicYear::factory(),
            'course_id' => Course::factory(),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => '8'.fake()->unique()->numerify('#########'),
            'dob' => '2007-03-21',
            'gender' => Gender::Male,
            'category' => StudentCategory::Obc,
            'blood_group' => 'O+',
            'address_line' => '45, Ring Road',
            'city' => 'Ahmedabad',
            'state' => 'Gujarat',
            'pincode' => '380001',
            'previous_school' => 'City Higher Secondary School',
            'previous_marks' => '78.40',
            'guardian_name' => fake()->name('male'),
            'guardian_relation' => GuardianRelation::Father,
            'guardian_phone' => '9'.fake()->unique()->numerify('#########'),
            'guardian_email' => null,
            'guardian_occupation' => 'Farmer',
            'status' => AdmissionStatus::Submitted,
        ];
    }
}
