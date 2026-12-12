<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\MarkStatus;
use App\Models\Division;
use App\Models\Exam;
use App\Models\MarkSheet;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MarkSheet>
 */
class MarkSheetFactory extends Factory
{
    public function definition(): array
    {
        return [
            'exam_id' => Exam::factory(),
            'subject_id' => Subject::factory(),
            'division_id' => Division::factory(),
            'status' => MarkStatus::Draft,
            'submitted_by' => null,
            'submitted_at' => null,
            'verified_by' => null,
            'verified_at' => null,
            'return_comment' => null,
            'reopen_reason' => null,
        ];
    }
}
