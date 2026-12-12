<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\MarkStatus;
use App\Models\Mark;
use App\Models\MarkSheet;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Mark>
 */
class MarkFactory extends Factory
{
    public function definition(): array
    {
        return [
            'mark_sheet_id' => MarkSheet::factory(),
            'exam_id' => fn (array $a) => MarkSheet::query()->whereKey($a['mark_sheet_id'])->value('exam_id'),
            'subject_id' => fn (array $a) => MarkSheet::query()->whereKey($a['mark_sheet_id'])->value('subject_id'),
            'student_id' => Student::factory(),
            'internal_marks' => '25.00',
            'external_marks' => '55.00',
            'is_absent' => false,
            'status' => MarkStatus::Draft,
            'entered_by' => null,
            'verified_by' => null,
        ];
    }
}
