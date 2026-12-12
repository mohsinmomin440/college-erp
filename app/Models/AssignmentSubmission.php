<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasAuditTrail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Student submission for an assignment (unique per assignment + student).
 *
 * @property int $id
 * @property int $assignment_id
 * @property int $student_id
 * @property int $upload_id
 * @property Carbon $submitted_at
 * @property bool $is_late
 * @property string|null $marks
 * @property string|null $feedback
 * @property int|null $graded_by
 * @property Carbon|null $graded_at
 * @property-read Assignment $assignment
 * @property-read Student $student
 * @property-read Upload $upload
 * @property-read User|null $grader
 */
#[Fillable([
    'assignment_id', 'student_id', 'upload_id', 'submitted_at', 'is_late',
    'marks', 'feedback', 'graded_by', 'graded_at',
])]
class AssignmentSubmission extends Model
{
    use HasAuditTrail;

    protected function casts(): array
    {
        return [
            'submitted_at' => 'datetime',
            'is_late' => 'boolean',
            'marks' => 'decimal:2',
            'graded_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Assignment, $this> */
    public function assignment(): BelongsTo
    {
        return $this->belongsTo(Assignment::class);
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<Upload, $this> */
    public function upload(): BelongsTo
    {
        return $this->belongsTo(Upload::class);
    }

    /** @return BelongsTo<User, $this> */
    public function grader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'graded_by');
    }

    public function isGraded(): bool
    {
        return $this->graded_at !== null;
    }
}
