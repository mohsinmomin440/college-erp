<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Exam;
use App\Models\ExamSchedule;
use App\Models\Room;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ExamSchedule>
 */
class ExamScheduleFactory extends Factory
{
    public function definition(): array
    {
        return [
            'exam_id' => Exam::factory(),
            'subject_id' => Subject::factory(),
            'date' => '2026-11-12',
            'start_time' => '10:00:00',
            'end_time' => '13:00:00',
            'room_id' => Room::factory(),
            'max_marks' => 70,
        ];
    }
}
