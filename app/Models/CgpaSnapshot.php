<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\CgpaSnapshotFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $student_id
 * @property int $semester_id
 * @property int $exam_id
 * @property string|null $cgpa
 * @property int $total_credits
 * @property int $earned_credits
 * @property-read Student $student
 * @property-read Semester $semester
 * @property-read Exam $exam
 */
#[Fillable(['student_id', 'semester_id', 'exam_id', 'cgpa', 'total_credits', 'earned_credits'])]
class CgpaSnapshot extends Model
{
    /** @use HasFactory<CgpaSnapshotFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'cgpa' => 'decimal:2',
            'total_credits' => 'integer',
            'earned_credits' => 'integer',
        ];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<Semester, $this> */
    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    /** @return BelongsTo<Exam, $this> */
    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }
}
