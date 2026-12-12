<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Exam;
use App\Models\HallTicket;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<HallTicket>
 */
class HallTicketFactory extends Factory
{
    public function definition(): array
    {
        return [
            'student_id' => Student::factory(),
            'exam_id' => Exam::factory(),
            'ticket_no' => 'HT/1/'.str_pad((string) fake()->unique()->numberBetween(1, 9999), 4, '0', STR_PAD_LEFT),
            'blocked_reasons' => null,
            'override_by' => null,
            'override_reason' => null,
            'issued_at' => now(),
            'verification_id' => (string) Str::ulid(),
        ];
    }
}
